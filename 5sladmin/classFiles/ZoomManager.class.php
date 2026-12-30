<?php
/**
 * ZoomManager.class.php
 * Zoom API 學院開課系統對接核心類別（PHP 8.3）
 * Server-to-Server OAuth、Token 快取、課程管理、學員註冊、課後報表、雲端錄影下載
 *
 * 使用原則：API 呼叫失敗一律丟例外（ZoomApiException 或 RuntimeException），請用 try/catch。
 */

class ZoomApiException extends RuntimeException
{
    public function __construct(
        string $message,
        int $httpCode,
        public readonly int $zoomCode = 0
    ) {
        parent::__construct($message, $httpCode); // getCode() = HTTP 狀態碼
    }
}

class ZoomUltimateCourseManager
{
    private const API_BASE         = 'https://api.zoom.us/v2';
    private const TOKEN_URL        = 'https://zoom.us/oauth/token';
    private const DEFAULT_TIMEZONE = 'Asia/Taipei';
    private const MAX_429_RETRIES  = 2;
    private const MAX_RETRY_WAIT   = 5; // 秒；超過代表可能是每日上限，不在網頁請求中空等

    private string $clientId;
    private string $clientSecret;
    private string $accountId;
    private string $cacheDir;
    private string $accessToken = '';
    private int $lastHttpCode   = 0;

    /**
     * @param ?string $cacheDir Token 快取目錄，建議指定網站根目錄以外的專用資料夾；
     *                          未指定時讀環境變數 ZOOM_TOKEN_CACHE_DIR，再退回系統暫存區
     */
    public function __construct(
        string $clientId,
        string $clientSecret,
        string $accountId,
        bool $forceRefreshToken = false,
        ?string $cacheDir = null
    ) {
        $this->clientId     = trim($clientId);
        $this->clientSecret = trim($clientSecret);
        $this->accountId    = trim($accountId);

        $cacheDir ??= getenv('ZOOM_TOKEN_CACHE_DIR')
            ?: sys_get_temp_dir() . '/fsl_zoom_' . substr(hash('sha256', __DIR__), 0, 16);
        $this->cacheDir = rtrim($cacheDir, '/');

        $this->accessToken = $this->getAccessToken($forceRefreshToken);
    }

    public function getLastHttpCode(): int
    {
        return $this->lastHttpCode;
    }

    /** 僅供後端使用。請勿輸出到網頁、網址或 log。下載錄影請改用 downloadRecording() */
    public function getCurrentAccessToken(): string
    {
        return $this->accessToken;
    }

    /* =========================================================
     * Token 與 HTTP
     * ========================================================= */

    private function getAccessToken(bool $forceRefresh = false): string
    {
        $cacheFile = $this->cacheDir . '/token_' . hash('sha256', $this->accountId . '|' . $this->clientId) . '.json';

        if (!$forceRefresh && is_file($cacheFile)) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (!empty($cached['access_token']) && time() < (int)($cached['expires_at'] ?? 0)) {
                return (string)$cached['access_token'];
            }
        }

        $response = $this->sendRequest(
            self::TOKEN_URL,
            'POST',
            ['grant_type' => 'account_credentials', 'account_id' => $this->accountId],
            [
                'Authorization: Basic ' . base64_encode($this->clientId . ':' . $this->clientSecret),
                'Content-Type: application/x-www-form-urlencoded',
            ]
        );
        $result = json_decode($response, true);

        if (empty($result['access_token'])) {
            error_log("[Zoom] OAuth 失敗 HTTP {$this->lastHttpCode}: {$response}");
            throw new ZoomApiException('Zoom OAuth 認證失敗', $this->lastHttpCode);
        }

        $ttl = max(300, (int)($result['expires_in'] ?? 3600) - 600); // 提前 10 分鐘過期
        $this->writeTokenCache($cacheFile, [
            'access_token' => $result['access_token'],
            'expires_at'   => time() + $ttl,
        ]);

        return (string)$result['access_token'];
    }

    /** 先寫暫存檔再改名，避免併發時讀到寫一半的內容；快取失敗不影響主流程 */
    private function writeTokenCache(string $cacheFile, array $data): void
    {
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0700, true) && !is_dir($this->cacheDir)) {
            error_log('[Zoom] 無法建立 Token 快取目錄');
            return;
        }

        $tmp = @tempnam($this->cacheDir, 'tk');
        if ($tmp === false) {
            return;
        }
        @chmod($tmp, 0600);

        if (@file_put_contents($tmp, json_encode($data)) === false || !@rename($tmp, $cacheFile)) {
            @unlink($tmp);
            error_log('[Zoom] Token 快取寫入失敗');
        }
    }

    /** 只允許把憑證送往 Zoom 的 HTTPS 網域 */
    private function assertZoomUrl(string $url): void
    {
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $host   = strtolower((string)parse_url($url, PHP_URL_HOST));

        if ($scheme !== 'https' || ($host !== 'zoom.us' && !str_ends_with($host, '.zoom.us'))) {
            throw new InvalidArgumentException('拒絕將 Zoom 憑證送往非 Zoom 網址');
        }
    }

    /**
     * 通用 cURL 發送器：401 自動換 Token 重試一次，429 短暫等待後重試。
     * 回傳原始回應字串，不檢查 HTTP 狀態（一般呼叫請走 api()）。
     */
    public function sendRequest(
        string $absoluteUrl,
        string $method = 'GET',
        $data = null,
        ?array $customHeaders = null,
        bool $isRetry = false
    ): string {
        $this->assertZoomUrl($absoluteUrl);
        $method = strtoupper($method);
        $url    = $absoluteUrl;

        if ($method === 'GET' && is_array($data) && $data !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($data);
        }

        for ($attempt = 0; ; $attempt++) {
            $retryAfter = null;
            $headers    = $customHeaders ?? [
                'Authorization: Bearer ' . $this->accessToken,
                'Content-Type: application/json',
            ];

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_HEADERFUNCTION => function ($handle, string $line) use (&$retryAfter): int {
                    if (stripos($line, 'Retry-After:') === 0) {
                        $value      = trim(substr($line, 12));
                        $retryAfter = ctype_digit($value) ? (int)$value : PHP_INT_MAX;
                    }
                    return strlen($line);
                },
            ]);

            if ($method !== 'GET' && $data !== null) {
                $isForm = $customHeaders !== null && is_array($data);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $isForm
                    ? http_build_query($data)
                    : json_encode($data, JSON_THROW_ON_ERROR));
            }

            $response           = curl_exec($ch);
            $this->lastHttpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($response === false) {
                throw new RuntimeException(
                    'Zoom 連線失敗（請檢查網路、VPN、防火牆、DNS 或 CA 憑證）：' . curl_error($ch)
                );
            }

            $wait = $retryAfter ?? 1;
            if ($this->lastHttpCode === 429 && $attempt < self::MAX_429_RETRIES && $wait <= self::MAX_RETRY_WAIT) {
                sleep(max(1, $wait));
                continue;
            }
            break;
        }

        if ($this->lastHttpCode === 401 && $customHeaders === null && !$isRetry) {
            $this->accessToken = $this->getAccessToken(true);
            return $this->sendRequest($absoluteUrl, $method, $data, null, true);
        }

        return $response;
    }

    /** 呼叫 Zoom API，非 2xx 一律丟例外 */
    private function api(string $method, string $path, ?array $data = null): array
    {
        $raw  = $this->sendRequest(self::API_BASE . $path, $method, $data);
        $json = json_decode($raw, true);
        $json = is_array($json) ? $json : [];

        if ($this->lastHttpCode < 200 || $this->lastHttpCode >= 300) {
            error_log("[Zoom] {$method} {$path} HTTP {$this->lastHttpCode}: {$raw}");
            throw new ZoomApiException(
                (string)($json['message'] ?? 'Zoom API 錯誤'),
                $this->lastHttpCode,
                (int)($json['code'] ?? 0)
            );
        }

        return $json;
    }

    /** 會議 ID（純數字，容許貼上時夾帶空白） */
    private function meetingId(int|string $meetingId): string
    {
        $id = preg_replace('/\s+/', '', (string)$meetingId);
        if (!ctype_digit($id)) {
            throw new InvalidArgumentException('會議 ID 格式錯誤');
        }
        return $id;
    }

    /** 報表與錄影可用數字 ID 或單場 UUID；特定 UUID 需兩次編碼 */
    private function meetingIdOrUuid(int|string $value): string
    {
        $value   = trim((string)$value);
        $compact = preg_replace('/\s+/', '', $value);

        if (ctype_digit($compact)) {
            return $compact;
        }
        if ($value === '') {
            throw new InvalidArgumentException('會議 ID 或 UUID 不可空白');
        }
        if (str_starts_with($value, '/') || str_contains($value, '//')) {
            return rawurlencode(rawurlencode($value));
        }
        return rawurlencode($value);
    }

    /* =========================================================
     * 課程（會議室）
     * ========================================================= */

    /**
     * 建立課程會議室。
     * type: 2 = 單次預約會議；8 = 週期性固定時間（必須傳 $options['recurrence']）
     * start_time 格式：Y-m-d\TH:i:s（以 timezone 指定的當地時間解讀）
     */
    public function createCourse(string $topic, int $type = 2, array $options = [], bool $isSecured = true): array
    {
        if (!in_array($type, [2, 8], true)) {
            throw new InvalidArgumentException('學員註冊制僅支援 type 2 或 8');
        }
        if ($type === 8 && empty($options['recurrence'])) {
            throw new InvalidArgumentException('週期課程必須提供 recurrence');
        }

        $userId   = trim((string)($options['admin_user_id'] ?? 'me'));
        $timezone = (string)($options['timezone'] ?? self::DEFAULT_TIMEZONE);

        $body = [
            'topic'      => $topic,
            'type'       => $type,
            'start_time' => $options['start_time']
                ?? (new DateTimeImmutable('+1 hour', new DateTimeZone($timezone)))->format('Y-m-d\TH:i:s'),
            'duration'   => (int)($options['duration'] ?? 60),
            'timezone'   => $timezone,
            'settings'   => [
                'join_before_host'                => (bool)($options['join_before_host'] ?? false),
                'mute_upon_entry'                 => (bool)($options['mute_upon_entry'] ?? true),
                'watermark'                       => (bool)($options['watermark'] ?? false),
                'approval_type'                   => (int)($options['approval_type'] ?? 0), // 0 = 自動核准
                'registrants_email_notification'  => false, // 改由品牌信寄送
                'registrants_confirmation_email'  => false,
                'waiting_room'                    => $isSecured && (bool)($options['waiting_room'] ?? !($options['join_before_host'] ?? false)),
                'jbh_time'                        => (int)($options['jbh_time'] ?? 0), // 0 = 隨時；5、10、15 分鐘前
                'meeting_authentication'          => $isSecured && (bool)($options['require_zoom_login'] ?? false),
                'auto_recording'                  => (string)($options['auto_recording'] ?? 'none'), // none / local / cloud
            ],
        ];

        if ($type === 8) {
            $body['recurrence'] = $options['recurrence'];
            // 1 = 註冊一次參加全部；2 = 每堂分別註冊；3 = 註冊一次並自選堂次
            $body['settings']['registration_type'] = (int)($options['registration_type'] ?? 1);
        }

        if ($isSecured) {
            // 密碼必須放在最外層
            $body['password'] = (string)($options['password'] ?? random_int(10000000, 99999999));
        }

        return $this->api('POST', '/users/' . rawurlencode($userId) . '/meetings', $body);
    }

    /** 更新會議室（改期、改標題、改時長） */
    public function updateCourse(int|string $meetingId, array $updateData): bool
    {
        if (isset($updateData['start_time'])) {
            $updateData += ['timezone' => self::DEFAULT_TIMEZONE];
        }
        $this->api('PATCH', '/meetings/' . $this->meetingId($meetingId), $updateData);
        return true;
    }

    /** 刪除 / 取消會議室 */
    public function deleteCourse(int|string $meetingId): bool
    {
        $this->api('DELETE', '/meetings/' . $this->meetingId($meetingId));
        return true;
    }

    /** 取得會議資料（含 occurrences、即時的 start_url） */
    public function getMeeting(int|string $meetingId): array
    {
        return $this->api('GET', '/meetings/' . $this->meetingId($meetingId));
    }
    // $startUrl = $zoom->getMeeting($meetingId)['start_url'];    

    /** 週期會議：只調整某一堂（改期、改時長） */
    public function updateOccurrence(int|string $meetingId, string $occurrenceId, array $updateData): bool
    {
        $this->api('PATCH', $this->occurrencePath($meetingId, $occurrenceId), $updateData);
        return true;
    }

    /** 週期會議：只取消某一堂（停課）。deleteCourse() 會刪掉整梯 */
    public function deleteOccurrence(int|string $meetingId, string $occurrenceId): bool
    {
        $this->api('DELETE', $this->occurrencePath($meetingId, $occurrenceId));
        return true;
    }

    private function occurrencePath(int|string $meetingId, string $occurrenceId): string
    {
        // 空值會讓 Zoom 把操作套用到整個系列，必須擋下
        if (trim($occurrenceId) === '') {
            throw new InvalidArgumentException('occurrence_id 不可空白');
        }
        return '/meetings/' . $this->meetingId($meetingId) . '?occurrence_id=' . rawurlencode(trim($occurrenceId));
    }

    /* =========================================================
     * 學員註冊
     * ========================================================= */

    /**
     * 註冊學員並取得專屬連結。
     * 請將回傳的 registrant_id、join_url 與本地 student_id 一起存入資料庫。
     * 注意：回傳的 id 是會議 ID，不是學員 ID。
     */
    public function addStudentToCourse(int|string $meetingId, string $email, string $firstName, string $lastName = ''): array
    {
        return $this->register($meetingId, $email, $firstName, $lastName);
    }

    /**
     * 同上，另外附帶 student_id 自訂欄位。
     * 該會議必須先設定好標題為 student_id 的註冊題目。
     * 簽到對應請以資料庫中的 registrant_id 為準，不要依賴此欄位。
     */
    public function addStudentToCourseWithCustomId(
        int|string $meetingId,
        string $email,
        string $firstName,
        string $lastName,
        int|string $studentId
    ): array {
        return $this->register($meetingId, $email, $firstName, $lastName, [
            'custom_questions' => [['title' => 'student_id', 'value' => (string)$studentId]],
        ]);
    }

    private function register(
        int|string $meetingId,
        string $email,
        string $firstName,
        string $lastName,
        array $extra = []
    ): array {
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
            throw new InvalidArgumentException('Email 格式錯誤');
        }

        $body = [
            'email'      => $email,
            'first_name' => trim($firstName) !== '' ? trim($firstName) : '學員',
            'last_name'  => trim($lastName),
        ] + $extra;

        return $this->api('POST', '/meetings/' . $this->meetingId($meetingId) . '/registrants', $body);
    }

    /** 取消學員註冊資格（退費、取消報名） */
    public function cancelStudentRegistration(int|string $meetingId, string $registrantId, string $registrantEmail): bool
    {
        $this->api('PUT', '/meetings/' . $this->meetingId($meetingId) . '/registrants/status', [
            'action'      => 'cancel',
            'registrants' => [['id' => $registrantId, 'email' => trim($registrantEmail)]],
        ]);
        return true;
    }

    /* =========================================================
     * 課後報表與錄影
     * ========================================================= */

    /** 出席名單（自動翻頁）。同一人多次進出會有多筆，計算時長請加總 */
    public function getAttendanceReport(int|string $meetingId): array
    {
        $path   = '/report/meetings/' . $this->meetingIdOrUuid($meetingId) . '/participants';
        $query  = ['page_size' => 300];
        $all    = [];

        do {
            $page = $this->api('GET', $path, $query);
            array_push($all, ...($page['participants'] ?? []));
            $query['next_page_token'] = $page['next_page_token'] ?? '';
        } while ($query['next_page_token'] !== '');

        $page['participants']    = $all;
        $page['next_page_token'] = '';
        return $page;
    }

    /** 課堂問答 */
    public function getQAReport(int|string $meetingId): array
    {
        return $this->api('GET', '/report/meetings/' . $this->meetingIdOrUuid($meetingId) . '/qa');
    }

    /** 課堂投票結果 */
    public function getPollReport(int|string $meetingId): array
    {
        return $this->api('GET', '/report/meetings/' . $this->meetingIdOrUuid($meetingId) . '/polls');
    }

    /** 雲端錄影檔案清單（下載請將 download_url 交給 downloadRecording） */
    public function getCloudRecordings(int|string $meetingId): array
    {
        return $this->api('GET', '/meetings/' . $this->meetingIdOrUuid($meetingId) . '/recordings');
    }

    /**
     * 由後端下載錄影檔。$savePath 由程式決定，請勿直接使用使用者輸入。
     * 大檔案建議用 CLI / Cron 執行，避免網頁逾時。
     */
    public function downloadRecording(string $downloadUrl, string $savePath, bool $isRetry = false): void
    {
        $this->assertZoomUrl($downloadUrl);

        $partPath = $savePath . '.part';
        $fp       = fopen($partPath, 'wb');
        if ($fp === false) {
            throw new RuntimeException('無法寫入錄影檔案');
        }

        $ch = curl_init($downloadUrl);
        curl_setopt_array($ch, [
            CURLOPT_FILE            => $fp,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_LOW_SPEED_LIMIT => 1024, // 連續 60 秒低於 1KB/s 視為中斷
            CURLOPT_LOW_SPEED_TIME  => 60,
            CURLOPT_HTTPHEADER      => ['Authorization: Bearer ' . $this->accessToken],
        ]);
        $ok                 = curl_exec($ch);
        $this->lastHttpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        fclose($fp);

        if ($ok && $this->lastHttpCode === 200 && rename($partPath, $savePath)) {
            return;
        }
        @unlink($partPath);

        if ($this->lastHttpCode === 401 && !$isRetry) {
            $this->accessToken = $this->getAccessToken(true);
            $this->downloadRecording($downloadUrl, $savePath, true);
            return;
        }

        throw new ZoomApiException('錄影下載失敗', $this->lastHttpCode);
    }
}
