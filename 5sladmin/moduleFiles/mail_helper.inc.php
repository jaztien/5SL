<?php
/**
 * mail_helper.php — 共用郵件函式庫（PHPMailer）
 *
 * 對外函式：
 *   _fn_email_sending(array $opts): array       主要發送函式（AJAX 與一般 PHP 皆可呼叫）
 *   _fn_html_to_email_safe(string $html): string 轉換 / 移除郵件客戶端無法解析的 HTML Tag
 *   _fn_embed_images(PHPMailer, string): string  將 <img> 轉為 CID 內嵌圖片
 *   _fn_load_mail_template(string, array): string 讀取模板並代入變數
 *
 * 安裝：composer require phpmailer/phpmailer
 */
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';
// require __DIR__ . '/PHPMailer/src/Exception.php';
// require __DIR__ . '/PHPMailer/src/PHPMailer.php';
// require __DIR__ . '/PHPMailer/src/SMTP.php';
/* ======================================================================
 * 設定
 * ==================================================================== */

/** 讀取 mail_config.php（只載入一次） */
function _fn_mail_config(?string $key = null, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/mail_config.php';
    }
    return $key === null ? $cfg : ($cfg[$key] ?? $default);
}

/* ======================================================================
 * 主要發送函式
 * ==================================================================== */

/**
 * 發送郵件。
 *
 * @param array $opts {
 *   to           string|array  收件人：'a@x.com' | 'a@x.com,b@x.com' | ['a@x.com'=>'姓名'] | [['email'=>..,'name'=>..]]
 *   subject      string        主旨（可用 {{變數}}，以 vars 代入，純文字不跳脫）
 *   template     string        模板名稱（templates/ 下，不含 .html，例如 'welcome'）
 *   html         string        直接給 HTML（與 template 擇一）
 *   vars         array         模板變數
 *   cc, bcc      string|array  格式同 to
 *   reply_to     string|array  格式同 to（取第一個）
 *   from_name    string        覆寫寄件人名稱（From 位址固定取自設定檔）
 *   attachments  array         一般附件：['/path/a.pdf', ['path'=>'/path/b.pdf','name'=>'報價單.pdf']]（僅限伺服器端使用）
 *   sanitize     array         傳給 _fn_html_to_email_safe() 的選項
 *   images       array         傳給 _fn_embed_images() 的選項（base_dir / base_url / max_bytes）
 * }
 * @return array{success:bool, message:string, error:?string}
 */
function _fn_email_sending(array $opts): array
{
    $result = ['success' => false, 'message' => '', 'error' => null];
    $mail   = null;

    try {
        $cfg = _fn_mail_config();

        // 1) 收件人與主旨
        $to = _fn_mail_normalize_addresses($opts['to'] ?? []);
        if (!$to) {
            throw new InvalidArgumentException('缺少收件人');
        }
        $vars    = (array)($opts['vars'] ?? []);
        $subject = _fn_mail_render_vars((string)($opts['subject'] ?? ''), $vars, false);
        $subject = trim((string)preg_replace('/[\r\n]+/', ' ', $subject)); // 防 header injection
        if ($subject === '') {
            throw new InvalidArgumentException('缺少主旨');
        }

        // 2) 取得 HTML：模板 或 直接字串
        if (!empty($opts['template'])) {
            $html = _fn_load_mail_template((string)$opts['template'], $vars);
        } elseif (isset($opts['html'])) {
            $html = (string)$opts['html'];
        } else {
            throw new InvalidArgumentException('需提供 template 或 html');
        }

        // 3) PHPMailer 基本設定
        $mail = new PHPMailer(true);
        $mail->CharSet  = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;

        if (!empty($cfg['smtp']['enabled'])) {
            $smtp = $cfg['smtp'];
            $mail->isSMTP();
            $mail->Host    = $smtp['host'];
            $mail->Port    = $smtp['port'];
            $mail->Timeout = $smtp['timeout'];
            if ($smtp['secure'] !== '') {
                $mail->SMTPSecure = $smtp['secure'];
            }
            if ($smtp['username'] !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $smtp['username'];
                $mail->Password = $smtp['password'];
            }
        } else {
            $mail->isMail();
        }

        $fromName = trim((string)preg_replace('/[\r\n]+/', ' ', (string)($opts['from_name'] ?? $cfg['from_name'])));
        $mail->setFrom($cfg['from_email'], $fromName);

        foreach ($to as [$email, $name]) {
            $mail->addAddress($email, $name);
        }
        foreach (_fn_mail_normalize_addresses($opts['cc'] ?? []) as [$email, $name]) {
            $mail->addCC($email, $name);
        }
        foreach (_fn_mail_normalize_addresses($opts['bcc'] ?? []) as [$email, $name]) {
            $mail->addBCC($email, $name);
        }
        $replyTo = _fn_mail_normalize_addresses($opts['reply_to'] ?? []);
        if ($replyTo) {
            $mail->addReplyTo($replyTo[0][0], $replyTo[0][1]);
        }

        // 4) 轉換不支援的 Tag → 內嵌圖片
        $html = _fn_html_to_email_safe($html, (array)($opts['sanitize'] ?? []));
        $html = _fn_embed_images($mail, $html, (array)($opts['images'] ?? []));

        // 5) 內容
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = $mail->html2text($html); // 純文字備用版本

        // 6) 一般附件
        foreach ((array)($opts['attachments'] ?? []) as $att) {
            $path = is_array($att) ? (string)($att['path'] ?? '') : (string)$att;
            $name = is_array($att) ? (string)($att['name'] ?? '') : '';
            if ($path === '' || !is_file($path)) {
                throw new RuntimeException('附件不存在：' . basename($path));
            }
            $mail->addAttachment($path, $name);
        }

        $mail->send();
        $result['success'] = true;
        $result['message'] = '郵件已送出';
    } catch (Throwable $e) {
        $detail = ($mail && $mail->ErrorInfo !== '') ? $mail->ErrorInfo : $e->getMessage();
        error_log('[mail] ' . $detail);
        $result['message'] = '郵件發送失敗';
        $result['error']   = $detail;
    }

    return $result;
}

/* ======================================================================
 * 模板
 * ==================================================================== */

/**
 * 讀取 templates/ 下的 HTML 模板並代入變數。
 *   {{name}}   → 經 htmlspecialchars 跳脫（預設，安全）
 *   {{{html}}} → 原樣輸出（僅限「伺服器自己產生」的 HTML，切勿放使用者輸入）
 */
function _fn_load_mail_template(string $template, array $vars = []): string
{
    // 只允許英數、底線、連字號與子目錄，避免路徑穿越
    if (!preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*$#', $template)) {
        throw new InvalidArgumentException('模板名稱不合法');
    }

    $dir  = realpath((string)_fn_mail_config('template_dir'));
    $file = $dir === false ? false : realpath($dir . '/' . $template . '.html');
    if ($file === false || !str_starts_with($file, $dir . DIRECTORY_SEPARATOR) || !is_file($file)) {
        throw new RuntimeException('找不到模板：' . $template);
    }

    $content = file_get_contents($file);
    if ($content === false) {
        throw new RuntimeException('無法讀取模板：' . $template);
    }
    return _fn_mail_render_vars($content, $vars, true);
}

/** 代入 {{var}} / {{{var}}}（單次掃描，避免變數值再被二次代入） */
function _fn_mail_render_vars(string $tpl, array $vars, bool $htmlEscape = true): string
{
    $get = static fn(string $k): string => (isset($vars[$k]) && is_scalar($vars[$k])) ? (string)$vars[$k] : '';

    $out = preg_replace_callback(
        '/\{\{\{\s*(\w+)\s*\}\}\}|\{\{\s*(\w+)\s*\}\}/',
        static function (array $m) use ($get, $htmlEscape): string {
            if (($m[1] ?? '') !== '') {                    // {{{raw}}}
                return $get($m[1]);
            }
            $v = $get($m[2]);                              // {{escaped}}
            return $htmlEscape ? htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $v;
        },
        $tpl
    );
    return $out ?? $tpl;
}

/* ======================================================================
 * 轉換無法解析的 HTML Tag（共用函式）
 * ==================================================================== */

/**
 * 將 HTML 轉成郵件客戶端較能解析的形式。
 *   1. HTML5 語意標籤（header/section/footer…）→ <div>，部分補上等效 inline style
 *   2. <picture> → 內含的 <img>
 *   3. 移除 script / iframe / video / form / svg… 等郵件不支援或有風險的標籤
 *   4. 移除 on* 事件屬性、javascript: 連結、srcset / data-* 等無意義屬性
 *
 * @param array $options {
 *   tag_map     array  覆寫轉換對照：['section'=>'div', 'mark'=>['span','background:#ff0;']]
 *   remove_tags array  覆寫移除清單（會與預設值合併）
 *   strip_style bool   true 時一併移除 <style>（預設保留，Gmail 等會自行處理）
 * }
 */
function _fn_html_to_email_safe(string $html, array $options = []): string
{
    if (trim($html) === '') {
        return '';
    }

    $tagMap = array_replace([
        'header' => 'div', 'footer' => 'div', 'section' => 'div', 'article' => 'div',
        'main'   => 'div', 'nav'    => 'div', 'aside'   => 'div', 'hgroup'  => 'div',
        'figure' => 'div', 'details'=> 'div', 'summary' => 'div', 'dialog'  => 'div',
        'figcaption' => ['p',    'margin:4px 0;font-size:12px;color:#666666;'],
        'mark'       => ['span', 'background-color:#ffff00;'],
        'button'     => 'span',
        'time'       => 'span', 'bdi' => 'span', 'bdo' => 'span',
    ], (array)($options['tag_map'] ?? []));

    $removeTags = array_unique(array_merge([
        'script', 'noscript', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'video', 'audio', 'source', 'track', 'canvas', 'svg', 'math',
        'form', 'input', 'select', 'option', 'optgroup', 'textarea', 'datalist',
        'link', 'base', 'template', 'slot',
    ], (array)($options['remove_tags'] ?? [])));
    if (!empty($options['strip_style'])) {
        $removeTags[] = 'style';
    }

    $dom = _fn_mail_dom_load($html);

    // <picture> → 其中的 <img>（必須在移除 <source> 之前處理）
    foreach (iterator_to_array($dom->getElementsByTagName('picture')) as $pic) {
        $imgs = $pic->getElementsByTagName('img');
        if ($imgs->length > 0 && $pic->parentNode) {
            $pic->parentNode->replaceChild($imgs->item(0), $pic);
        } else {
            $pic->parentNode?->removeChild($pic);
        }
    }

    // 移除不支援的標籤
    foreach ($removeTags as $tag) {
        foreach (iterator_to_array($dom->getElementsByTagName($tag)) as $node) {
            $node->parentNode?->removeChild($node);
        }
    }

    // 標籤轉換（保留屬性與子節點）
    foreach ($tagMap as $old => $spec) {
        $spec     = (array)$spec;
        $newTag   = (string)$spec[0];
        $addStyle = (string)($spec[1] ?? '');

        foreach (iterator_to_array($dom->getElementsByTagName((string)$old)) as $node) {
            if (!$node->parentNode) {
                continue;
            }
            $new = $dom->createElement($newTag);
            foreach ($node->attributes as $attr) {
                $new->setAttribute($attr->nodeName, $attr->nodeValue);
            }
            while ($node->firstChild) {
                $new->appendChild($node->firstChild);
            }
            if ($addStyle !== '') {
                $exist = rtrim(trim($new->getAttribute('style')), ';');
                $new->setAttribute('style', ($exist !== '' ? $exist . ';' : '') . $addStyle);
            }
            $node->parentNode->replaceChild($new, $node);
        }
    }

    // 屬性清理
    $dropAttrs = ['srcset', 'sizes', 'loading', 'decoding', 'contenteditable', 'draggable'];
    $urlAttrs  = ['href', 'src', 'action', 'formaction', 'xlink:href', 'background'];
    $xpath     = new DOMXPath($dom);
    $elements  = $xpath->query('//*');

    if ($elements !== false) {
        foreach ($elements as $el) {
            if (!$el instanceof DOMElement) {
                continue;
            }

            $remove = []; // 收集 DOMAttr 節點，迴圈結束後再移除
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->nodeName);

                if (str_starts_with($name, 'on') || str_starts_with($name, 'data-') || in_array($name, $dropAttrs, true)) {
                    $remove[] = $attr;
                    continue;
                }
                if (in_array($name, $urlAttrs, true)) {
                    $compact = (string)preg_replace('/[\x00-\x20]+/', '', (string)$attr->nodeValue);
                    $isBad   = preg_match('/^(javascript|vbscript):/i', $compact) === 1;
                    $isData  = preg_match('/^data:/i', $compact) === 1;
                    $okData  = $el->nodeName === 'img'
                        && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $compact) === 1;
                    if ($isBad || ($isData && !$okData)) {
                        $remove[] = $attr;
                    }
                }
            }
            foreach ($remove as $attrNode) {
                $el->removeAttributeNode($attrNode);
            }
        }
    }
    return _fn_mail_dom_save($dom);
}

/* ======================================================================
 * <img> → 內嵌圖片（CID）
 * ==================================================================== */

/**
 * 掃描 HTML 中所有 <img>，把可解析的圖片加入 $mail 的內嵌附件，並將 src 改寫為 cid:xxx。
 *   - 相對路徑 / 站內絕對路徑（/images/a.png）  → 以 base_dir 解析
 *   - 以 site_url 開頭的完整網址               → 對應回本機檔案
 *   - data:image/...;base64,...               → 解碼後內嵌
 *   - 其他網站的圖片、已是 cid: 的、找不到的檔案 → 保持原樣（不做遠端下載，避免 SSRF）
 * 同一張圖片出現多次只會內嵌一份。
 *
 * @param array $options base_dir / base_url / max_bytes（預設取自設定檔）
 */
function _fn_embed_images(PHPMailer $mail, string $html, array $options = []): string
{
    if (stripos($html, '<img') === false) {
        return $html;
    }

    $baseDir  = realpath((string)($options['base_dir'] ?? _fn_mail_config('image_base_dir')));
    $baseUrl  = rtrim((string)($options['base_url'] ?? _fn_mail_config('site_url', '')), '/');
    $maxBytes = (int)($options['max_bytes'] ?? _fn_mail_config('image_max_bytes', 2 * 1024 * 1024));
    $domain   = (string)_fn_mail_config('cid_domain', 'mail.local');
    if ($baseDir === false) {
        throw new RuntimeException('image_base_dir 不存在');
    }

    $allowed = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
    ];
    $dom   = _fn_mail_dom_load($html);
    $cache = []; // 圖片識別 => cid
    $seq   = 0;

    foreach (iterator_to_array($dom->getElementsByTagName('img')) as $img) {
        $src = trim($img->getAttribute('src'));
        if ($src === '' || stripos($src, 'cid:') === 0) {
            continue;
        }

        // A) data URI
        if (preg_match('#^data:(image/(?:png|jpe?g|gif|webp));base64,(.+)$#is', $src, $m)) {
            $bin = base64_decode((string)preg_replace('/\s+/', '', $m[2]), true);
            if ($bin === false || $bin === '' || strlen($bin) > $maxBytes) {
                continue;
            }
            $mime = strtolower($m[1]) === 'image/jpg' ? 'image/jpeg' : strtolower($m[1]);
            $key  = 'data:' . sha1($bin);
            if (!isset($cache[$key])) {
                $cid = substr(sha1($bin), 0, 20) . '@' . $domain;
                $ext = $allowed[$mime] ?? 'img';
                $mail->addStringEmbeddedImage($bin, $cid, 'image-' . (++$seq) . '.' . $ext, PHPMailer::ENCODING_BASE64, $mime);
                $cache[$key] = $cid;
            }
            $img->setAttribute('src', 'cid:' . $cache[$key]);
            continue;
        }

        // B) 本機檔案
        $path = _fn_mail_resolve_image_path($src, $baseDir, $baseUrl);
        if ($path === null || filesize($path) > $maxBytes) {
            continue;
        }
        $info = @getimagesize($path);
        $mime = is_array($info) ? (string)$info['mime'] : '';
        if (!isset($allowed[$mime])) {
            continue; // 不是支援的圖片格式
        }
        if (!isset($cache[$path])) {
            $cid = substr(sha1($path), 0, 20) . '@' . $domain;
            $mail->addEmbeddedImage($path, $cid, basename($path), PHPMailer::ENCODING_BASE64, $mime);
            $cache[$path] = $cid;
        }
        $img->setAttribute('src', 'cid:' . $cache[$path]);
    }

    return _fn_mail_dom_save($dom);
}

/** 將 <img src> 解析為 base_dir 之內的實體路徑；無法解析或超出範圍回傳 null */
function _fn_mail_resolve_image_path(string $src, string $baseDir, string $baseUrl): ?string
{
    $src = (string)preg_replace('/[?#].*$/', '', $src);

    if ($baseUrl !== '' && stripos($src, $baseUrl . '/') === 0) {
        $rel = substr($src, strlen($baseUrl));
    } elseif (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $src) || str_starts_with($src, '//')) {
        return null; // 外部網站圖片，不處理
    } else {
        $rel = $src;
    }

    $rel = rawurldecode($rel);
    if ($rel === '' || str_contains($rel, "\0")) {
        return null;
    }

    $real = realpath($baseDir . '/' . ltrim($rel, '/'));
    if ($real === false || !is_file($real) || !str_starts_with($real, $baseDir . DIRECTORY_SEPARATOR)) {
        return null; // 找不到，或試圖跳出 base_dir
    }
    return $real;
}

/* ======================================================================
 * 內部工具
 * ==================================================================== */

/** 以 UTF-8 載入 HTML 片段 / 完整文件為 DOMDocument */
function _fn_mail_dom_load(string $html): DOMDocument
{
    $dom  = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true); // HTML5 標籤會產生警告，忽略即可
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    foreach (iterator_to_array($dom->childNodes) as $node) {
        if ($node->nodeType === XML_PI_NODE) {
            $dom->removeChild($node);
        }
    }
    return $dom;
}

function _fn_mail_dom_save(DOMDocument $dom): string
{
    $out = $dom->saveHTML();
    return $out === false ? '' : trim($out);
}

/**
 * 將各種收件人格式統一為 [[email, name], ...]，並驗證 Email。
 */
function _fn_mail_normalize_addresses(mixed $input): array
{
    if (is_string($input)) {
        $input = preg_split('/[,;]+/', $input, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    $out = [];
    foreach ((array)$input as $k => $v) {
        if (is_array($v)) {
            $email = (string)($v['email'] ?? '');
            $name  = (string)($v['name'] ?? '');
        } elseif (is_string($k)) {          // ['a@x.com' => '姓名']
            $email = $k;
            $name  = (string)$v;
        } else {
            $email = (string)$v;
            $name  = '';
        }

        $email = trim($email);
        if (!PHPMailer::validateAddress($email)) {
            throw new InvalidArgumentException('Email 格式錯誤：' . $email);
        }
        $out[] = [$email, trim((string)preg_replace('/[\r\n]+/', ' ', $name))];
    }
    return $out;
}
