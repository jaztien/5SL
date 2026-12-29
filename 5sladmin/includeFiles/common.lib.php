<?php
/*
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
*/
require_once __DIR__ . '/secrets.inc.php';
///////////////////////////////system functions/////////////////////////////////////
//取得客戶端瀏覽器種類
function _FUN_GET_BROWSER() {}
//取得客戶端操作平臺
function _FUN_GET_OS() {}
//取得客戶端IP位置
function _FUN_GET_IPADD()
{
	if (isset($_SERVER)) {
		if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
			$ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
		} elseif (isset($_SERVER['HTTP_CLIENT_IP'])) {
			$ip = $_SERVER['HTTP_CLIENT_IP'];
		} else {
			$ip = $_SERVER['REMOTE_ADDR'];
		}
	} else {
		if (getenv('HTTP_X_FORWARDED_FOR')) {
			$ip = getenv('HTTP_X_FORWARDED_FOR');
		} elseif (getenv('HTTP_CLIENT_IP')) {
			$ip = getenv('HTTP_CLIENT_IP');
		} else {
			$ip = getenv('REMOTE_ADDR');
		}
	}
	return $ip;
}
/////////////////////////////// Configurations //////////////////////////////////////


/////////////////////////////// Date & Time ////////////////////////////////////////
//返回指定星期值的中文([星期(0-6)],[完整顯示])
function _FUN_WEEK_BIG5($weeK = 0, $fulL = false)
{
	$getWEEK[0] = '日';
	$getWEEK[1] = '一';
	$getWEEK[2] = '二';
	$getWEEK[3] = '三';
	$getWEEK[4] = '四';
	$getWEEK[5] = '五';
	$getWEEK[6] = '六';
	$getHEAD = $fulL == true ? '星期' : '';
	return $getHEAD . $getWEEK[$weeK];
}
//返回指定日期(YYYYMMDD)處於特定期間內布林值([起始日],[終止日])
function _FUN_INDATE($startDATE = '', $endDATE = '')
{
	$nowDATE = date('Ymd', time());
	if (empty($startDATE) == true && empty($endDATE) == true) return true;
	else {
		if (!empty($startDATE) && !empty($endDATE)) {
			if ($startDATE <= $nowDATE && $endDATE >= $nowDATE) return true;
			else return false;
		} elseif (!empty($startDATE) && empty($endDATE) == true) {
			if ($startDATE <= $nowDATE) return true;
			else return false;
		} elseif (empty($startDATE) == true && !empty($endDATE)) {
			if ($endDATE >= $nowDATE) return true;
			else return false;
		}
	}
}
//指定日期(YYYYMMDD)轉正式日期時間([日期],[分格符])
function _FUN_SHOWDATE($datE = '', $sP = '')
{
	if (!empty($datE) && !empty($sP)) return substr($datE, 0, 4) . $sP . substr($datE, 4, 2) . $sP . substr($datE, 6, 2);
	else return $datE;
}
//時間格式轉換([日期],[分格],[格式 (YYYYMMDD,YYYYMMDDHHMM,YYYYMMDDhhmmss)])
function _FUN_DATEFORMAT($datE = null, $sP = '', $typE = '')
{
	$yR = date('Y', strtotime($datE));
	$mN = date('m', strtotime($datE));
	$dY = date('d', strtotime($datE));
	$hR = date('H', strtotime($datE));
	$mI = date('i', strtotime($datE));
	$sD = date('s', strtotime($datE));
	if ($typE == 'YYYYMMDD') $rtn = $yR . $sP . $mN . $sP . $dY;
	elseif ($typE == 'YYYYMMDDhhmm') $rtn = $yR . $sP . $mN . $sP . $dY . ' ' . $hR . ':' . $mI;
	elseif ($typE == 'YYYYMMDDhhmmss') $rtn = $yR . $sP . $mN . $sP . $dY . ' ' . $hR . ':' . $mI . ':' . $sD;
	else $rtn = $datE;
	return $rtn;
}
//依TimeStamp取得當日日期 ([時間戳])
function _FUN_DAY_NUM($datE = null)
{
	if (empty($datE) == true) return 0;
	if (date("n", $datE) == 2) {
		if (date("Y", $datE) % 4 == 0) return 29;
		else return 28;
	} elseif (date("n", $datE) == 4 || date("n", $datE) == 6 || date("n", $datE) == 9 || date("n", $datE) == 11) return 30;
	else return 31;
}
/////////////////////////////// File & Folder /////////////////////////////////////
//取得檔案附檔名或HEADER _FUN_FILE_TYPE([檔案名稱],[附檔名(none or false|HEADER true)])
function _FUN_FILE_TYPE($filE = '', $heaD = false)
{
	$tempARR = explode('.', $filE);
	$tempTYPE = strtolower($tempARR[sizeof($tempARR) - 1]);
	if ($tempTYPE !== false) {
		if ($heaD == true) {
			$fileHEADS = array(
				"jpg" => "image/pjpeg",
				"jpge" => "image/pjpeg",
				"png" => "image/x-png",
				"bmp" => "image/bmp",
				"gif" => "image/gif",
				"wmv" => "video/x-ms-wmv",
				"mp3" => "audio/mpeg",
				"mpg" => "video/mpg",
				"mpeg" => "video/mpg",
				"rm" => "application/vnd.rn-realmedia",
				"swf" => "application/x-shockwave-flash",
				"asf" => "video/x-ms-asf",
				"asx" => "video/x-ms-asf",
				"avi" => "video/avi",
				"rmvb" => "application/vnd.rn-realmedia-vbr",
				"txt" => "text/plain",
				"doc" => "application/msword",
				"elx" => "application/vnd.ms-excel",
				"pdf" => "application/pdf",
				"ppt" => "application/vnd.ms-powerpoint",
				"html" => "text/html",
				"htm" => "text/html",
				"zip" => "application/x-zip-compressed"
			);
			$rtn = $fileHEADS[$tempTYPE];
			return !empty($rtn) ? $rtn : 'application/octet-stream';
		} else return $tempTYPE;
	} else return false;
}
function _FUN_FILE_BASETITLE($filE)
{
	$tempARR = explode('.', $filE);
	return !empty($tempARR[0]) ? $tempARR[0] : false;
}
//************************************ ****************************************//
//***************************** JSON 檔案分析處理 *******************************//
//************************************ ****************************************//
/**
 * 具備記憶體快取、檔案序列化快取、自動清理與錯誤日誌的共用函式
 * 
 * @param string $jsonPath JSON 檔案路徑
 * @param int $maxCacheAge 快取最大存活時間（秒），預設 7 天 (604800 秒)，若 <= 0 則不主動過期
 * @return array 解析後的陣列資料
 * $artiJS = _fn_getCachedJsonData(ADMIN_PATH . "jsonFiles/articles.json");
 */
function _fn_getCachedJsonData($jsonPath, $maxCacheAge = 604800)
{
	static $memoryCaches = array();

	// 自動校正相對路徑：若傳入路徑不存在，自動嘗試從 5sladmin/ 與專案根目錄解析
	if (!file_exists($jsonPath)) {
		$cleanRel = ltrim(preg_replace('#^(\./|\.\./)+#', '', str_replace('\\', '/', $jsonPath)), '/');
		$adminTry = dirname(__DIR__) . '/' . $cleanRel;
		$rootTry  = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2) . '/') . $cleanRel;
		if (file_exists($adminTry)) {
			$jsonPath = $adminTry;
		} elseif (file_exists($rootTry)) {
			$jsonPath = $rootTry;
		}
	}

	// 1. 記憶體靜態快取檢查
	if (isset($memoryCaches[$jsonPath])) {
		return $memoryCaches[$jsonPath];
	}

	if (!file_exists($jsonPath)) {
		error_log("[_fn_getCachedJsonData] 錯誤：找不到指定的 JSON 檔案: " . $jsonPath);
		return array();
	}

	$fileMTime = filemtime($jsonPath);
	$tempDir = sys_get_temp_dir();
	$cacheFile = $tempDir . '/5sl_jsoncache_' . md5($jsonPath) . '.cache';
	// 2. 檢查序列化快取檔案是否有效（存在、未過期、時間戳大於等於原檔）
	if (file_exists($cacheFile)) {
		$cacheMTime = filemtime($cacheFile);
		$isExpired = ($maxCacheAge > 0 && (time() - $cacheMTime) > $maxCacheAge);

		if (!$isExpired && $cacheMTime >= $fileMTime) {
			$serializedData = @file_get_contents($cacheFile);
			$cachedData = @unserialize($serializedData);

			if ($cachedData !== false) {
				$memoryCaches[$jsonPath] = $cachedData;
				return $cachedData;
			} else {
				error_log("[_fn_getCachedJsonData] 警告：快取檔還原 (unserialize) 失敗，將重新讀取: " . $cacheFile);
			}
		}
	}

	// 3. 重新讀取與解析 JSON
	$jsonGet = @file_get_contents($jsonPath);
	if ($jsonGet === false) {
		error_log("[_fn_getCachedJsonData] 錯誤：無法讀取檔案內容: " . $jsonPath);
		return array();
	}

	$jsonData = json_decode($jsonGet, true);
	if (json_last_error() !== JSON_ERROR_NONE) {
		error_log("[_fn_getCachedJsonData] 錯誤：JSON 解析失敗 (" . json_last_error_msg() . "): " . $jsonPath);
		return array();
	}

	$jsonData = $jsonData ?: array();

	// 4. 寫入序列化快取檔案
	$putResult = @file_put_contents($cacheFile, serialize($jsonData), LOCK_EX);
	if ($putResult === false) {
		error_log("[_fn_getCachedJsonData] 警告：無法寫入快取暫存檔到: " . $cacheFile);
	}

	// 5. 附帶清理機制：隨機抽樣 (約 1%) 清理系統暫存夾中過期的舊快取檔案，避免硬碟被垃圾塞爆
	if (mt_rand(1, 100) === 1) {
		_fn_cleanExpiredCaches($tempDir, $maxCacheAge);
	}

	$memoryCaches[$jsonPath] = $jsonData;
	return $jsonData;
}

/**
 * 輔助函式：清理暫存夾內超過存活期限的舊快取檔
 */
function _fn_cleanExpiredCaches($dir = '', $maxAge = 0)
{
	if ($maxAge <= 0) return;

	$files = glob($dir . '/5sl_jsoncache_*.cache');
	if ($files === false) return;

	$now = time();
	foreach ($files as $file) {
		if (is_file($file)) {
			// 若檔案年齡大於限制時間則刪除
			if (($now - @filemtime($file)) > $maxAge) {
				@unlink($file);
			}
		}
	}
}

function _fn_cleanAllCaches()
{
	$tempDir = sys_get_temp_dir();
	$files = glob($tempDir . '/5sl_jsoncache_*.cache');
	if ($files === false) return;
	foreach ($files as $file) {
		if (is_file($file)) {
			@unlink($file);
		}
	}
}

/**
 * 自動生成下拉選單中的 option 組成，取自預寫入的 json 檔案中，可自動偵測 json 的結構是單層還是複合式，
 * 複合式的選單結構的 value 之下，會有 key 為「title」（全稱）以及「short」（簡稱）的選擇
 *
 * @param array      $jsonArr 這個選單的JSON結構，單指選單部份而非整個JSON檔案的結構
 * @param int|string $selected 資料欄位中的值
 * @param int|bool   $class 外圓邊框底色
 * @param bool       $short 簡稱（通常控制在四個中文字元或是一個英文單字之內）
 * @return string 
 */
function get_json_value($jsonArr, $selected = '', $class = false, $short = false)
{
	if (!is_array($jsonArr) || empty($jsonArr)) {
		return false;
	}
	unset($jsonArr['_comment']);

	// 統一轉成字串；"0" 會保留，array_key_exists 會自動對應 int key
	if (!is_scalar($selected)) {
		return false;
	}
	$selected = (string) $selected;

	if (!array_key_exists($selected, $jsonArr)) {
		return false;
	}
	$item = $jsonArr[$selected];

	// 單層結構：直接回傳文字
	if (!is_array($item)) {
		return $item;
	}

	// 雙層結構：short 不存在時退回 text
	$valKey = $short ? 'short' : 'text';
	$text   = $item[$valKey] ?? $item['text'] ?? '';
	$icon	= !empty($item['icon']) ? '<i class="bi '. $item['icon'] .'"></i> ' : '';

	if (!$class) {
		return $icon . $text;
	}

	$classVal = !empty($item['class']) ? $item['class'] : 'text-bg-dark';
	$classEsc = htmlspecialchars($classVal, ENT_QUOTES, 'UTF-8');
	$textEsc  = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

	switch ((int) $class) {
		case 1: // 背景顏色 class
			return $classVal;
		case 2: // 文字顏色 class（text-bg-primary → text-primary）
			return str_replace(['text-bg-', '_bg'], ['text-', ''], $classVal);
		case 3: // 小 Badge
			return '<span class="badge ' . $classEsc . '">' . $icon . $textEsc . '</span>';
		case 4: // 大 Badge
			return '<span class="badge-lg fw-bold ' . $classEsc . '">' . $icon . $textEsc . '</span>';
		default:
			return $icon . $text;
	}
}
/**
 * 從 5sl_configurations.json 快速讀取設定（支援單一純值、單一項目陣列、群組陣列與自動解密）
 *
 * @param string $key     傳入 config_code（如 'sys_version'）或 config_group 名稱（如 'zoom'）
 * @param string $mode    回傳模式：
 *                        - 'value'        (預設)：直接回傳該 config_code 的 config_value 純值
 *                        - 'item'         ：回傳該單一 config_code 的完整子層陣列（含 config_crypt / config_value / config_autoload）
 *                        - 'group'        ：回傳整個群組的完整結構陣列（如 'zoom' 底下的所有項目）
 *                        - 'group_values' ：回傳整個群組簡化後的 ['config_code' => 'config_value'] 一維陣列
 * @param mixed  $default 查無該設定時的預設回傳值
 * @return mixed
 */
function get_config_value(string $key, string $mode = 'value', $default = null)
{
	static $groupedCache = null;
	static $flatCache    = null;

	if ($groupedCache === null) {
		$jsonPath     = __DIR__ . '/../jsonFiles/5sl_configurations.json';
		$raw          = function_exists('_fn_getCachedJsonData')
			? _fn_getCachedJsonData($jsonPath)
			: (json_decode((string)@file_get_contents($jsonPath), true) ?: []);
		$groupedCache = is_array($raw) ? $raw : [];
		$flatCache    = !empty($groupedCache) ? array_merge(...array_values($groupedCache)) : [];
	}

	// 輔助解密閉包：若 config_crypt 為 '1' 且存在解密函式則自動解密
	$decodeItemValue = function (array $item) {
		$val = $item['config_value'] ?? '';
		if ((string)($item['config_crypt'] ?? '0') === '1' && $val !== '' && function_exists('_fn_secure_crypto')) {
			return _fn_secure_crypto((string)$val, 'de');
		}
		return $val;
	};

	// 模式 3A：取得整個群組的完整結構陣列（如 get_config_value('zoom', 'group')）
	if ($mode === 'group') {
		if (!isset($groupedCache[$key]) || !is_array($groupedCache[$key])) {
			return $default ?? [];
		}
		$resGroup = $groupedCache[$key];
		foreach ($resGroup as $cCode => $cItem) {
			if (is_array($cItem)) {
				$resGroup[$cCode]['config_value'] = $decodeItemValue($cItem);
			}
		}
		return $resGroup;
	}

	// 模式 3B：取得整個群組精簡後的 ['config_code' => 'config_value'] 鍵值對陣列
	if ($mode === 'group_values') {
		if (!isset($groupedCache[$key]) || !is_array($groupedCache[$key])) {
			return $default ?? [];
		}
		$simpleMap = [];
		foreach ($groupedCache[$key] as $cCode => $cItem) {
			if (is_array($cItem)) {
				$simpleMap[$cCode] = $decodeItemValue($cItem);
			}
		}
		return $simpleMap;
	}

	// 模式 2：取得單一 config_code 的完整子層陣列（如 get_config_value('sys_version', 'item')）
	if ($mode === 'item' || $mode === 'array') {
		if (!isset($flatCache[$key]) || !is_array($flatCache[$key])) {
			return $default;
		}
		$item = $flatCache[$key];
		$item['config_value'] = $decodeItemValue($item);
		return $item;
	}

	// 模式 1（預設 'value'）：直接取得單一 config_value 純值（如 get_config_value('sys_version')）
	if (!isset($flatCache[$key]) || !is_array($flatCache[$key])) {
		return $default;
	}
	return $decodeItemValue($flatCache[$key]);
}
//************************************ ****************************************//
//******************************* FORM 元件處理 ********************************//
//************************************ ****************************************//
/**
 * 自動生成下拉選單中的 option 組成，取自預寫入的 json 檔案中，可自動偵測 json 的結構是單層還是複合式，
 * 複合式的選單結構的 value 之下，會有 key 為「title」（全稱）以及「short」（簡稱）的選擇
 *
 * @param array      $jsonArr 這個選單的JSON結構，單指選單部份而非整個JSON檔案的結構
 * @param int|string $selected 資料欄位中的值
 * @param bool       $showPH 是否輸出值為“”的選項，通常為選項說明，即為 Placeholder，值為1時 disabled，值大於1時 selected
 * @param bool       $short 簡稱（通常控制在四個中文字元或是一個英文單字之內）
 * @param array		 $blocks 哪些選項 disabled
 * @return string 
 * 
 * 範例： init_select_options($artJS['artimode'],[1],false,true,[2]);
 * 代表由「$artJS['artimode']」取得的陣列中，移除 value="2"，並選中 value="1" 的 <option></option>
 * ，並且顯示長版文字，以及 value="" 的 頂端「說明」option，如「--請選擇文章模板模式--」
 */

function init_select_options($jsonArr, $selected = '', $showPH = 1, $short = false, $blocks = [])
{
	$jsonlayer = 0;
	if (is_array($jsonArr) && !empty($jsonArr)) {
		unset($jsonArr['_comment']);
		$firstItem = reset($jsonArr);
		if (is_array($firstItem)) {
			$jsonlayer = 1;
		}
	} else {
		return false;
	}

	// 統一把 selected 轉成「字串陣列」，"0" 也會被保留
	if (is_array($selected)) {
		$selectedArr = array_map('strval', $selected);
	} elseif ($selected === null || $selected === false || $selected === '') {
		$selectedArr = [];
	} else {
		$selectedArr = array_values(array_filter(
			array_map('trim', explode(',', (string) $selected)),
			static fn(string $v): bool => $v !== ''
		));
	}

	// blocks 同樣統一成字串陣列
	$blockArr = (is_array($blocks) && !empty($blocks)) ? array_map('strval', $blocks) : [];

	$optionSTR = "";
	$valKey = $short ? "short" : "text";
	foreach ($jsonArr as $key => $value) {
		if ($jsonlayer) {
			$value = $value[$valKey];
		}
		$keyStr = (string) $key; // 陣列 key 可能被轉成 int，統一轉字串

		if ($keyStr === '') {
			if (!empty($showPH)) {
				if ($showPH == 1) {
					$optionSTR .= "<option value=''>{$value}</option>";
				} else {
					$optionSTR .= "<option value='' disabled>{$value}</option>";
				}
			}
			continue;
		}

		$optionSTR .= "<option value='{$keyStr}'";
		if (in_array($keyStr, $blockArr, true)) {
			$optionSTR .= " disabled";
		} elseif (in_array($keyStr, $selectedArr, true)) {
			$optionSTR .= " selected";
		}
		$optionSTR .= ">{$value}</option>";
	}
	return $optionSTR;
}
//************************************ ****************************************//
//******************************* CURRENCY INFO ********************************//
//************************************ ****************************************//
function _GET_CURR_PRICE($vaL = 0, $ratE = 1, $deC = 0, $eliM = 0, $spL = 1)
{ //$eliM 0-保留0 1-去除0  $spL 0-不加','  1-加','
	$getSPL = "";
	if (!empty($vaL)) {
		$getSPL = intval($spL) == 0 ? "" : ",";
		$getVAL = number_format($vaL / $ratE, intval($deC), '.', $getSPL);
		if ($deC > 0 && $eliM == 1) {
			$valARR = @explode('.', $getVAL);
			if (intval($valARR[1]) == 0) $getVAL = $valARR[0];
			else {
				$post = "";
				for ($i = 1; $i <= $deC; $i++) {
					if (intval(substr($valARR[1], 0 - $i, 1)) > 0) {
						$post = substr($valARR[1], 0, ($deC + 1) - $i);
						break;
					}
				}
				$getVAL = !empty($post) ? $valARR[0] . "." . $post : $valARR[0];
			}
		}
		return $getVAL;
	} else return $eliM == 1 ? 0 : number_format(0, intval($deC), '.', $getSPL);
}
//----------------------------------- ONLINE PAYMENT -------------------------------------	
function _GET_PAY_TYPE($typE = 0)
{
	switch ($typE) {
		case 1:
			return '信用卡';
			break;
		case 2:
			return '虛擬帳號轉帳';
			break;
		case 4:
			return 'WebATM';
			break;
		case 8:
			return '便利商店';
			break;
		case 9:
			return '7-11 ibon付款';
			break;
		case 10:
			return '中國銀聯卡';
			break;
		case 11:
			return 'PayPal';
			break;
		case 12:
			return '全家 FamiPort';
			break;
		default:
			return false;
			break;
	}
}
//----------------------------------- ONLINE PAYMENT -------------------------------------	


//-- --------------------------------------------------------------------------------- --//
//-- -------------------------------- New Functions----------------------------------- --//
//-- --------------------------------------------------------------------------------- --//
//取得前一頁網頁檔案名稱
/*
function _fn_get_prepage($include_extension = true)
{
	// 檢查是否有來源網址
	if (!isset($_SERVER['HTTP_REFERER']) || empty($_SERVER['HTTP_REFERER'])) {
		return false;
	}
	// 解析網址路徑 (例如: /folder/index.php)
	$path = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH);
	if (!$path) {
		return false;
	}

	// 取得檔案名稱 (例如: index.php)
	$filename = basename($path);

	// 如果不包含副檔名 (例如只要 "index")
	if (!$include_extension) {
		$filename = pathinfo($filename, PATHINFO_FILENAME);
	}

	return $filename;
}
*/
//---------- 判斷網址是否存在 ----------  Prepare job
function _fn_url_ifexists($url = '')
{
	$headers = @get_headers($url);
	return stripos($headers[0], "200 OK") ? true : false;
}

/*
function func_logToString($stR = '', $params = null)
{
	foreach ($params as $parameter_key => $parameter) {
		$array_parameter_found = true;
		$stR = preg_replace("/@" . $parameter_key . "/", $parameter, $stR);
		// removes array form $params
		unset($params[$parameter_key]);
	}
	return $stR;
}

function func_getPageGroup($ni = 0)
{
	$strARR[1] = "管理首頁控制檯";
	$strARR[2] = "系統設定管理";
	$strARR[3] = "會員管理";
	$strARR[4] = "課程商品管理";
	$strARR[5] = "知識庫文章管理";
	$strARR[6] = "訊息傳遞管理";
	$strARR[7] = "會員活動服務管理";
	$strARR[8] = "廣告登載投放管理";
	$strARR[9] = "財務會計資料管理";
	if (isset($strARR[$ni])) {
		return $strARR[$ni];
	} else {
		return false;
	}
}

function _fn_getLogString($rVal = '', $oStr = '')
{
	// 💡 關鍵修正：將 $oStr 強制轉為 string，把 null 轉成 ""，完美解決 PHP 8.1+ 警告
	$template_text = (string)$oStr;

	$params = [];

	// 型態正規化邏輯（維持不變）
	if (is_array($rVal)) {
		$params = $rVal;
	} elseif (is_string($rVal)) {
		$rVal = trim($rVal);
		if (strpos($rVal, '[') === 0 && substr($rVal, -1) === ']') {
			$decoded = json_decode($rVal, true);
			$params = is_array($decoded) ? $decoded : [$rVal];
		} elseif ($rVal !== '') {
			$params = explode(',', $rVal);
		}
	}

	$params = array_map('strval', $params);

	// 執行取代（採用您提議的 ?? 現代化寫法）
	$message = preg_replace_callback('/\{(\d+)\}/u', function ($matches) use ($params) {
		$array_index = (int)$matches[1];
		return $params[$array_index] ?? $matches[0];
	}, $template_text);

	return $message !== '' ? $message : '**沒有對應的樣板資料**';
}

*/
//------------------
function _fn_token_verify($uid = '', $key = '', $time = '', $token = '', $skiptime = false)
{
	if (empty($uid) || empty($key) || empty($time) || empty($token)) {
		return array('exit' => true, 'rtn' => json_encode(array('done' => 0, 'code' => '0000', 'des' => '遺失 TOKEN 驗證值，操作失敗並終止！請重新操作或聯絡相關管理人員！！')));
	} else {
		$v_recall = $uid . '|' . _fn_safe_dec_name($key) . '|' . $time;
		$v_recall = _fn_secure_crypto($v_recall);
		if ($token != $v_recall) {
			return array('exit' => true, 'rtn' => json_encode(array('done' => 0, 'code' => '0000', 'des' => 'TOKEN 驗證值比對不符，操作失敗並終止！請重新操作或聯絡相關管理人員！！')));
		} else {
			if ($skiptime == false && time() > $time) {
				return array('exit' => true, 'rtn' => json_encode(array('done' => 0, 'code' => '0000', 'des' => 'TOKEN 使用期限已過，操作失敗並終止！請重新登入！！')));
			}
		}
	}
	return array('exit' => false);
}
//************************************ ****************************************//
//***************************** 安全代碼/加密解密函式 ****************************//
//************************************ ****************************************//
function _fn_hash_hmac($str = '')
{
	if (!defined('SECURE_HMAC_KEY')) return $str;
	$stringHash = hash_hmac(
		'sha256',
		$str,
		SECURE_HMAC_KEY
	);
	return $stringHash ?? $str;
}
//------------------- Password Encrypt/Decrypt
//password_hash(【string】, PASSWORD_DEFAULT);
//password_verify(【decrypted Password】, 【encrypted Password】);
//----------------_fn_FH_crypto()-- 這個加解密功能準備被取代
function _fn_FH_crypto($str = '', $crypto = 'de')
{
	if (!defined('FSL_FH_CRYPTO_PASS')) return '';
	$passCode = FSL_FH_CRYPTO_PASS;
	$encryptMode = 'AES-256-CBC';
	$keyCode = substr(hash('sha256', $passCode, true), 0, 32);
	$ivCode = $passCode;
	if ($crypto == 'de') {
		$crypted = openssl_decrypt(base64_decode($str), $encryptMode, $keyCode, OPENSSL_RAW_DATA, $ivCode);
	} else {
		$crypted = base64_encode(openssl_encrypt($str, $encryptMode, $keyCode, OPENSSL_RAW_DATA, $ivCode));
	}
	return empty($crypted) || $crypted == false ? '' : $crypted;
}

//動態隨機金鑰加解密
//JazNOTE:每次加密的字串都不同，但是解碼後的字串保持原始是一樣的
function _fn_secure_crypto($str = '', $action = 'en')
{
	if (!defined('SECURE_CRYPTO_KEY')) return '';
	$passCode = SECURE_CRYPTO_KEY;
	$encryptMode = 'AES-256-CBC';
	$keyCode = substr(hash('sha256', $passCode, true), 0, 32);
	if ($action === 'de') {
		$rawBinary = base64_decode($str);
		if (strlen($rawBinary) < 32) return ''; 
		$ivCode = substr($rawBinary, 0, 16);
		$ciphertext = substr($rawBinary, 16);
		$decrypted = openssl_decrypt($ciphertext, $encryptMode, $keyCode, OPENSSL_RAW_DATA, $ivCode);
		return $decrypted ?: '';
	} else {
		$ivCode = openssl_random_pseudo_bytes(16);
		$ciphertext = openssl_encrypt($str, $encryptMode, $keyCode, OPENSSL_RAW_DATA, $ivCode);
		return base64_encode($ivCode . $ciphertext);
	}
}

/** 安全解密會員姓名（相容未加密之廠商名稱或明文） */
function _fn_safe_dec_name($val = '')
{
	$val = (string)($val ?? '');
	if ($val === '' || !function_exists('_fn_secure_crypto')) return $val;
	$dec = _fn_secure_crypto($val, 'de');
	return ($dec !== false && $dec !== '') ? $dec : $val;
}

function _fn_FHMD5_encrypt($str = '')
{
	$origString = md5($str);
	$saltH = substr($origString, 0, 12);
	$saltT = substr($origString, -12);
	return md5($saltH . $str . $saltT);
}
//************************************ ****************************************//
//********************************* 圖像處理函式 ********************************//
//************************************ ****************************************//
function _fn_image_upload($imgUp = '', $patH = '', $newW = 800, $newH = 600)
{
	$imgUpRtn = true;
	if ($imgUp == "@DELETE@") {
		if (
			!@unlink($patH . '_.jpg') || !@unlink($patH . '_thumb.jpg') || !@unlink($patH . '_tiny.jpg')
		) {
			$imgUpRtn = false;
		}
	} else {
		$image_array_1 = explode(";", $imgUp);
		$image_array_2 = explode(",", $image_array_1[1]);
		$imgUp = base64_decode($image_array_2[1]);
		if (file_put_contents($patH . '_.jpg', $imgUp) !== false) {
			chmod($patH . '_.jpg', 0755);
			$toThumb = _fn_resize_crop($patH . '_.jpg', $patH . '_thumb.jpg', (int)($newW / 2), (int)($newH / 2));
			if ($toThumb) {
				chmod($patH . '_thumb.jpg', 0755);
				$toTiny = _fn_resize_crop($patH . '_.jpg', $patH . '_tiny.jpg', (int)($newW / 4), (int)($newH / 4));
				if ($toTiny) {
					chmod($patH . '_tiny.jpg', 0755);
				} else {
					@unlink($patH . '_thumb.jpg');
					$imgUpRtn = false;
				}
			} else {
				@unlink($patH . '_.jpg');
				$imgUpRtn = false;
			}
		} else {
			$imgUpRtn = false;
		}
		//---------------- 製作縮圖 ----------------//
	}
	return $imgUpRtn;
}
function _fn_image_unlink($patH = '')
{
	$imgUpRtn = true;
	if (file_exists($patH . '_.jpg')) {
		if (!@unlink($patH . '_.jpg')) {
			$imgUpRtn = false;
		}
	}
	if (file_exists($patH . '_thumb.jpg')) {
		if (!@unlink($patH . '_thumb.jpg')) {
			$imgUpRtn = false;
		}
	}
	if (file_exists($patH . '_tiny.jpg')) {
		if (!@unlink($patH . '_tiny.jpg')) {
			$imgUpRtn = false;
		}
	}
	return $imgUpRtn;
}
//取得圖像指定等比長寬 ([圖像路徑],[指定寬],[指定長])
function _fn_image_newsize($patH = '', $newW = 0, $newH = 0)
{
	list($Mwidth, $Mheight) = @getimagesize($patH);
	$landscape = $Mwidth > $Mheight ? 1 : 0;
	$nMwidth = $newW;
	$nMheight = ceil(($nMwidth * $Mheight) / $Mwidth);
	if ($nMheight < $newH) {
		$nMheight = $newH;
		$nMwidth = floor(($Mwidth * $nMheight) / $Mheight);
	}
	$arr = array('LANDSCAPE' => $landscape, 'WIDTH' => $nMwidth, 'HEIGHT' => $nMheight);
	return $arr;
}
function _fn_resize_image($file = null, $target = '', $w = 0, $h = 0, $crop = FALSE)
{
	list($width, $height) = getimagesize($file);
	$r = $width / $height;
	if ($crop) {
		if ($width > $height) {
			$width = ceil($width - ($width * abs($r - $w / $h)));
		} else {
			$height = ceil($height - ($height * abs($r - $w / $h)));
		}
		$newwidth = $w;
		$newheight = $h;
	} else {
		if ($w / $h > $r) {
			$newwidth = $h * $r;
			$newheight = $h;
		} else {
			$newheight = $w / $r;
			$newwidth = $w;
		}
	}
	$src = @imagecreatefromjpeg($file);
	$dst = @imagecreatetruecolor($newwidth, $newheight);
	@imagecopyresampled($dst, $src, 0, 0, 0, 0, $newwidth, $newheight, $width, $height);
	@imagejpeg($dst, $target, 75);
	return $dst;
}
//$img_to_resize = _fn_resize_image(‘path-to-jpg-image’, 250, 250);
function _fn_resize_crop($source_file = '', $dst_dir = '', $max_width = 0, $max_height = 0, $quality = 80)
{
	$imgsize = getimagesize($source_file);
	$width = $imgsize[0];
	$height = $imgsize[1];
	$mime = $imgsize['mime'];
	switch ($mime) {
		case 'image/gif':
			$image_create = "imagecreatefromgif";
			$image = "imagegif";
			break;
		case 'image/png':
			$image_create = "imagecreatefrompng";
			$image = "imagepng";
			$quality = 7;
			break;
		case 'image/jpeg':
			$image_create = "imagecreatefromjpeg";
			$image = "imagejpeg";
			$quality = 80;
			break;
		default:
			return false;
			break;
	}
	$dst_img = @imagecreatetruecolor($max_width, $max_height);
	$src_img = $image_create($source_file);
	$width_new = $height * $max_width / $max_height;
	$height_new = $width * $max_height / $max_width;
	if ($width_new > $width) {
		$h_point = (($height - $height_new) / 2);
		@imagecopyresampled($dst_img, $src_img, 0, 0, 0, $h_point, $max_width, $max_height, $width, $height_new);
	} else {
		$w_point = (($width - $width_new) / 2);
		@imagecopyresampled($dst_img, $src_img, 0, 0, $w_point, 0, $max_width, $max_height, $width_new, $height);
	}
	$image($dst_img, $dst_dir, $quality);
	if ($dst_img) {
		@imagedestroy($dst_img);
	}
	if ($src_img) {
		@imagedestroy($src_img);
	}
	return $dst_img;
}
function _fn_image_autothumb($source_file = '', $dst_dir = '', $longsize = 0, $quality = 80)
{
	$imgsize = @getimagesize($source_file);
	$width = $imgsize[0];
	$height = $imgsize[1];
	$mime = $imgsize['mime'];
	switch ($mime) {
		case 'image/gif':
			$image_create = "imagecreatefromgif";
			$image = "imagegif";
			break;
		case 'image/png':
			$image_create = "imagecreatefrompng";
			$image = "imagepng";
			$quality = 7;
			break;
		case 'image/jpeg':
			$image_create = "imagecreatefromjpeg";
			$image = "imagejpeg";
			$quality = 80;
			break;
		default:
			return false;
			break;
	}
	if ($width > $height) {
		$r = $height / $width;
		$width_new = $longsize;
		$height_new = $width_new * $r;
	} else if ($height > $width) {
		$r = $width / $height;
		$height_new = $longsize;
		$width_new = $height_new * $r;
	} else {
		$width_new = $longsize;
		$height_new = $longsize;
	}
	$dst_img = @imagecreatetruecolor($width_new, $height_new);
	$src_img = $image_create($source_file);
	@imagecopyresampled($dst_img, $src_img, 0, 0, 0, 0, $width_new, $height_new, $width, $height);

	$image($dst_img, $dst_dir, $quality);
	if ($dst_img) {
		@imagedestroy($dst_img);
	}
	if ($src_img) {
		@imagedestroy($src_img);
	}
	return $dst_img;
}
//************************************ ****************************************//
//********************************* 地址與區劃 **********************************//
//************************************ ****************************************//
function _fn_get_citydistrict($distCode = '')
{
	if (empty($distCode) || strlen($distCode) != 4) {
		return false;
	}

	$citY = substr($distCode, 0, 2);
	$locJS = _fn_getCachedJsonData(dirname(__DIR__) . "/jsonFiles/locations.json");
	$getCityarea = ($locJS[$citY]['text'] ?? '') . ($locJS[$citY]['district'][$distCode] ?? '');

	return $getCityarea;
}
function _fn_get_fulladdress($citY = '', $disT = '', $adD = '', $sep = '')
{
	$getCityarea = '';
	$getOnlyAdd = '';
	$getFullAdd = '';
	$getGEOAdd = '';
	if ($sep == 'dash') {
		$sep = '-';
	} elseif ($sep == 'blank') {
		$sep = ' ';
	} elseif ($sep == 'dot') {
		$sep = '.';
	} elseif ($sep == 'underline') {
		$sep = '_';
	}
	if (empty($citY) && empty($disT) && empty($adD)) {
		return false;
	}
	if (!empty($adD)) {
		$getOnlyAdd = preg_replace("/\s+/", "", _fn_str_f2h($adD));
		$getOnlyAdd = _fn_tai_2tai($getOnlyAdd);
	}
	if (!empty($citY) && !empty($disT)) {
		$locJS = _fn_getCachedJsonData(dirname(__DIR__) . "/jsonFiles/locations.json");
		$getOnlyAdd = str_replace([$locJS[$citY]['text'], $locJS[$citY]['district']], '', $getOnlyAdd);
		$getCityarea = $locJS[$citY]['text'] . $sep . $locJS[$citY]['district'][$disT];
		$getFullAdd = $getCityarea . $getOnlyAdd;
	}
	if (!empty($getFullAdd)) {
		$getGEOAdd = strchr($getFullAdd, "號", true) . "號";
	}
	return array("cityarea" => $getCityarea, "addonly" => $getOnlyAdd, "fulladd" => $getFullAdd, "geoadd" => $getGEOAdd);
}
//將主要地區文字「臺」轉換為簡寫「台」，以統一標準
function _fn_tai_2tai($str = '')
{
	//「臺」
	$f = array("臺灣", "臺北", "臺中", "臺南", "臺東");
	//半形英數字及符號
	$h = array("台灣", "台北", "台中", "台南", "台東");
	return str_replace($f, $h, $str);
}

//
function _fn_get_datetimeformat($datetimeStr = '')
{
	if (strlen($datetimeStr) < 12) {
		return false;
	}
	$getY = substr($datetimeStr, 0, 4);
	$getM = '-' . substr($datetimeStr, 4, 2);
	$getD = '-' . substr($datetimeStr, 6, 2);
	$getH = ' ' . substr($datetimeStr, 8, 2);
	$getI = ':' . substr($datetimeStr, 10, 2);
	$getS = ':00';
	if (strlen($datetimeStr) == 14) {
		$getS = ':' . substr($datetimeStr, 12, 2);
	}
	return $getY . $getM . $getD . $getH . $getI . $getS;
}
//////////////////////////// 擷取網頁內容 //////////////////////////
function _fn_load_contents($sourceUrl = '', $curl = false)
{ //此方式試用特定設定的站點
	if (empty($sourceUrl)) {
		return false;
	}
	if ($curl == true) {
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $sourceUrl);
		curl_setopt($ch, CURLOPT_HEADER, 0);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		//curl_setopt($ch, CURLOPT_USERAGENT, "Google Bot");
		//curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
		$rtnConts = curl_exec($ch);
		curl_close($ch);
		//if (empty($rtnConts)){ return false; }
	} else { //當不用 CURL 時
		$rtnConts = @file_get_contents($sourceUrl); //直接使用 PHP 內建函式 file_get_contents
	}
	return $rtnConts;
}
//---------------- 截取兩個指定字串中間的字串 ---------------------//
function _fn_get_between($str = '', $start = 0, $end = 0)
{
	$start_pos = mb_stripos($str, $start);
	$end_pos = mb_stripos($str, $end);
	$getBetween = mb_substr($str, $start_pos + mb_strlen($start), $end_pos - $start_pos - mb_strlen($start));
	return $getBetween;
}
//---- 陣列轉JASON字串 ---- Prepare job
function _fn_str_arr2str($arr = null)
{
	if (count($arr) > 0) {
		$string = "[";
		foreach ($arr as $v) {
			$string .= '"' . $v . '",';
		}
		$string = substr($string, 0, -1) . "]";
	} else {
		$string = '[]';
	}
	return $string;
}

//------------------ SMS Options ------------------------
function _fn_SMS_messageSend($id = 0, $to = '', $mess = '', $delay = '')
{
	if (empty($id) || empty($to) || empty($mess)) {
		$rtn = array('smsdone' => '0', 'smsdes' => '遺失重要傳遞值，請重新操作!!');
		return false;
	}
	$curl = curl_init();
	// url
	$url = 'https://smsapi.mitake.com.tw/api/mtk/SmSend?'; //https://smsapi.mitake.com.tw/api/mtk/SmSend?CharsetURL=UTF-8
	$url .= 'CharsetURL=UTF-8';
	// parameters
	$data = 'username=90113379SMS'; //username=90113379SMS&password=Sms90113379&dstaddr=0919218661&smbody=testAPI
	$data .= '&password=Sms90113379';
	$data .= '&dstaddr=' . $to;
	$data .= '&smbody=' . urlencode($mess); //'親愛的會員,您的 5SeasonLife 人生第五季的簡訊驗證碼為 123456 ,請於5分鐘內完成驗證,謝謝!'
	if (!empty($delay) || !is_numeric($delay)) {
		$data .= '&dlvtime=' . $delay;
	} //預約發送
	// 設定curl網址
	curl_setopt($curl, CURLOPT_URL, $url);
	// 略過SSL驗證
	curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
	// 設定Header
	curl_setopt($curl, CURLOPT_HTTPHEADER, array("Content-type: application/x-www-form-urlencoded"));
	curl_setopt($curl, CURLOPT_POST, 1);
	curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
	curl_setopt($curl, CURLOPT_HEADER, 0);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
	// 執行
	$output = curl_exec($curl);
	curl_close($curl);
	$output = preg_replace("/\r\n|\n|\r|\s/", ",", trim($output));
	$output = preg_replace("/\[[0-9]\],/", "", $output);
	$output = str_replace('=', '":"', $output);
	$output = str_replace(',', '","', $output);
	$output = '{"' . $output . '"}';
	$respJS = json_decode($output, true); // msgid // statuscode // AccountPoint
	$exArr = array('smsdone' => $respJS['statuscode'] <= 4 ? 1 : 0, 'smsdes' => $respJS['statuscode'] <= 4 ? '成功發送簡訊!!' : '發送簡訊失敗!!', 'mbid' => $id);
	//$exArr = array('mbid'=>$id);
	$rtnArray = array_merge($exArr, $respJS);
	return $rtnArray;
}
//------------------ Invoice Options ------------------------
function _fn_invoice_getToken($curlData = array())
{

	$curlData = array(
		'Seed' => 'PiggyTailOnMyCat',
		'Authorization' => 'MWY1ZmM2MjhlYzVlZGUyZWIxNjY0MTM4NWY4MGM5MmRjYTZiYWJkMTdjYjk4MGNmYWY5ODZmYjIwNDg4N2QwNQ==',
		'SellerID' => '90113379'
	);
	//202412071749// P9IUD5A3dTEPjwUbGIE2KQ==

	$curlData = json_encode($curlData);

	$curl = curl_init();
	$EGUIurl = 'http://eguitest.uxifs.com/eGUICenter/Account/Auth'; //測試取得驗證碼
	//$EGUIurl = 'https://egui.uxifs.com/eGUICenter/Account/Auth';//正式取得驗證碼
	//$EGUIurl = 'https://eguitest.uxifs.com/cbe/Published/eInvoiceService.asmx';//測試
	//$EGUIurl = 'https://egui.uxifs.com/eivo/Published/eInvoiceService.asmx';//正式

	// 設定curl網址
	curl_setopt($curl, CURLOPT_URL, $EGUIurl);
	// 略過SSL驗證
	curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
	curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
	// 設定Header
	curl_setopt($curl, CURLOPT_HTTPHEADER, array(
		'Content-Type: application/json',
		'Content-Length: ' . strlen($curlData)
	));
	curl_setopt($curl, CURLOPT_POST, true);
	curl_setopt($curl, CURLOPT_POSTFIELDS, $curlData); //json_data
	curl_setopt($curl, CURLOPT_HEADER, false);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

	$output = curl_exec($curl);
	curl_close($curl);

	//$output = json_decode($output, true);

	return $output;
}
//------------------ Invoice Options ------------------------
function _fn_invoice_requestSend($curlData = array())
{
	$curlData = $curlData;
}

//------------------ Export/Import Verification ----------------
function _fn_csvio_getdata($filE = '', $getAll = false)
{
	$fpPath = dirname(__DIR__) . "/dataFiles/csvio/" . ltrim($filE, '/\\');
	if (!is_file($fpPath)) return false;
	$fpFsize = filesize($fpPath) + 1;
	$fpInfo = array();
	if (($handle = fopen($fpPath, "r")) !== FALSE) {
		$fpRow = 1;
		while ($data = fgetcsv($handle, $fpFsize, ",")) {
			if ($fpRow == 1) {
				for ($c = 0; $c < 8; $c++) {
					$fpInfo['verify'][$c] = $data[$c];
				}
			} elseif ($fpRow == 2) {
				$num = count($data);
				for ($c = 0; $c < $num; $c++) {
					$fpInfo['column'][$c] = $data[$c];
				}
				if ($getAll == false) {
					break;
				}
			} elseif ($fpRow == 3) {
				//continue;
			} else {
				$num = count($data);
				for ($c = 0; $c < $num; $c++) {
					$fpInfo['data'][$fpRow - 4][$c] = $data[$c];
				}
			}
			$fpRow++;
		}
		fclose($handle);
		return $fpInfo;
	}
	return false;
}

//************************************ ****************************************//
//********************************* 圖像上傳函式 ********************************//
//************************************ ****************************************//
//--------------- _fn_upload_multi 多圖像檔案上傳函式（課程商品管理使用） --------------
function _fn_upload_multi($attachARR = null, $basePath = '', $imgBase = '', $fleBase = '', $thumbSize = [608, 342], $tinySize = [400, 225])
{
	if (empty($attachARR) || (empty($basePath) && (!empty($thumbSize) || !empty($tinySize))) || (!empty($basePath) && !empty($imgBase) && (empty($thumbSize) && empty($tinySize)))) {
		return array(
			'upCount' => 0,
			'upDone' => 0,
			'defaultIMG' => '',
			'defaultFLE' => '',
			'defaultLNK' => '',
			'doUpdateArr' => null
		);
	}
	$defaultUpArr = array('photos' => '', 'files' => '', 'links' => '');
	$upCount = 0; //預計上傳的檔案數量
	$upDone = 0; //實際完成上傳的檔案數量
	$photoDeleteNum = 0;
	//$subFolder=ceil(intval($merchID)/100);
	//$basePath = "../uploadFiles/md/".$subFolder;
	//$basePath = $basePath.$subFolder.'/';
	if (!is_dir($basePath)) {
		mkdir($basePath, 0755, true);
	}
	//$targetArr = array('photos'=>$basePath."/mdimg_".$merchID."_",'files'=>$basePath."/mdfile_".$merchID."_");
	$targetArr = array('photos' => $basePath . $imgBase, 'files' => $basePath . $fleBase, 'links' => '');
	$doUpdateArr = array();
	$dolinkArr = array();
	foreach ($targetArr as $key => $val) {
		if (!isset($attachARR[$key]) || count($attachARR[$key]) == 0) {
			continue;
		}
		$uploadARR = $attachARR[$key];
		$cnt_upload = count($uploadARR);
		//$cnt_upload = count($attachARR[$key]);
		for ($i = 0; $i < $cnt_upload; $i++) {
			if ($key == 'photos' || $key == 'files') { //當為圖檔或是檔案時
				$uContent = isset($uploadARR[$i]['src']) ? $uploadARR[$i]['src'] : '';
				$uIdx = isset($uploadARR[$i]['fileUpID']) ? $uploadARR[$i]['fileUpID'] : '';
				$uDefault = isset($uploadARR[$i]['default']) ? $uploadARR[$i]['default'] : '';
				if ($uIdx == '') {
					continue;
				}
				//---------- 佈局檔案描述內容 ----------
				$uTitle = isset($uploadARR[$i]['fileTitle']) ? $uploadARR[$i]['fileTitle'] : '';
				$uDes = isset($uploadARR[$i]['fileDes']) ? $uploadARR[$i]['fileDes'] : '';
				$uNote = isset($uploadARR[$i]['note']) ? $uploadARR[$i]['note'] : '';
				//-----------------------------------
				if (!empty($uContent)) {
					$upCount++;
					//data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/
					$contSplit = explode(";", $uContent);
					$mime_split = explode("/", $contSplit[0]);
					$upExt = strtolower($mime_split[1]);
					if ($upExt == 'jpeg') {
						$upExt = 'jpg';
					}
					$getDataSplit = explode(",", $contSplit[1]);
					$uptoPath = $val . $uIdx . "_";
					$uptoName = $uptoPath . "." . $upExt;
					$uData = base64_decode($getDataSplit[1]);
					if (file_put_contents($uptoName, $uData)) { //992*558
						chmod($uptoName, 0755);
						if ($key == 'photos' && $upExt == 'jpg') {
							if ($thumbSize && count($thumbSize) > 0) {
								_fn_resize_image($uptoName, $uptoPath . "thumb." . $upExt, $thumbSize[0], $thumbSize[1]);
							}
							if ($tinySize && count($tinySize) > 0) {
								_fn_resize_image($uptoPath . "thumb." . $upExt, $uptoPath . "tiny." . $upExt, $tinySize[0], $tinySize[1]);
							}
						}
						$upDone++;
						//[寫入JSON後儲存至欄位merch_fileinfo]
						$doUpdateArr[$key][$uIdx]['title'] = $uTitle;
						$doUpdateArr[$key][$uIdx]['des'] = $uDes;
						$doUpdateArr[$key][$uIdx]['note'] = $uNote;
					}
				} //if (!empty($uContent))
				else {
					if ($key == 'photos' && $uDefault == '') {
						$deleteLink = $basePath . $imgBase . $uIdx; //delete link
						@unlink($deleteLink . "_.jpg");
						@unlink($deleteLink . "_thumb.jpg");
						@unlink($deleteLink . "_tiny.jpg");
						$photoDeleteNum++;
					}
				}
			} elseif ($key == 'links') {
				$uContent = isset($uploadARR[$i]['linkurl']) ? $uploadARR[$i]['linkurl'] : '';
				$uIdx = isset($uploadARR[$i]['linkUpID']) ? $uploadARR[$i]['linkUpID'] : '';
				$uDefault = isset($uploadARR[$i]['default']) ? $uploadARR[$i]['default'] : '';
				$uPlatform = isset($uploadARR[$i]['platform']) ? $uploadARR[$i]['platform'] : '';
				if ($uIdx == '') {
					continue;
				}
				//---------- 佈局檔案描述內容 ----------
				$uTitle = isset($uploadARR[$i]['linkTitle']) ? $uploadARR[$i]['linkTitle'] : '';
				$uDes = isset($uploadARR[$i]['linkDes']) ? $uploadARR[$i]['linkDes'] : '';
				$uNote = isset($uploadARR[$i]['note']) ? $uploadARR[$i]['note'] : '';
				//-----------------------------------
				if (!empty($uContent)) {
					//[寫入JSON後儲存至欄位merch_fileinfo]
					$upCount++;
					$dolinkArr[$uIdx]['linkurl'] = $uContent;
					$dolinkArr[$uIdx]['linkUpID'] = $uIdx;
					$dolinkArr[$uIdx]['default'] = $uDefault;
					$dolinkArr[$uIdx]['platform'] = $uPlatform;
					$dolinkArr[$uIdx]['linkTitle'] = $uTitle;
					$dolinkArr[$uIdx]['linkDes'] = $uDes;
					$dolinkArr[$uIdx]['note'] = $uNote;
					$upDone++;
				}
			}
			if ($uDefault) {
				$defaultUpArr[$key] = $uIdx;
			}
		} //for
	} //foreach

	return array(
		'upCount' => $upCount,
		'upDone' => $upDone,
		'defaultIMG' => $defaultUpArr['photos'],
		'defaultFLE' => $defaultUpArr['files'],
		'defaultLNK' => $defaultUpArr['links'],
		'doUpdateArr' => $doUpdateArr,
		'dolinkArr' => $dolinkArr,
		'doPhotoDel' => $photoDeleteNum
	);
}
//--------------- _fn_upload_multi 多圖像檔案上傳函式（課程商品管理使用） --------------
function _fn_upload_avatar($imgUp = null, $currID = 0, $upPath = '', $thumbSize = [128, 128], $tinySize = [64, 64])
{
	if (empty($imgUp) || empty($currID) || empty($upPath)) {
		return array('imgUpRtn' => false, 'imgUpDes' => '遺失重要傳遞值，操作失敗', 'newUpPhoto' => '');
	}
	$cleanSub  = ltrim($upPath, '/\\') . $currID;
	$diskBase  = dirname(__DIR__) . '/uploadFiles/' . $cleanSub;
	$origPath  = $diskBase . '_.jpg';
	$thumbPath = $diskBase . '_thumb.jpg';
	$tinyPath  = $diskBase . '_tiny.jpg';
	$newUpPhoto = '';
	$imgUpRtn = false;
	$imgUpDes = '';
	if ($imgUp == '@DELETE@') {
		if (
			@unlink($origPath) &&
			@unlink($thumbPath) &&
			@unlink($tinyPath)
		) {
			$imgUpRtn = true;
			$imgUpDes = ',並成功刪除圖像';
			if ($cleanSub === 'ad/adphoto_' . CF_AD_ID) {
				$_SESSION['SESS_AD_THUMB'] = 'imageFiles/nopic_user_128x128.jpg';
				$newUpPhoto = ADMIN_PATH . 'imageFiles/nopic_user_200x200.jpg';
			}
		}
	} else {
		$image_array_1 = explode(";", $imgUp);
		$image_array_2 = explode(",", $image_array_1[1]);
		$imgUp = base64_decode($image_array_2[1]);
		if (file_put_contents($origPath, $imgUp) !== false) {
			chmod($origPath, 0755);
		}
		$toThumb = _fn_resize_crop($origPath, $thumbPath, $thumbSize[0], $thumbSize[1]);
		if ($toThumb) {
			chmod($thumbPath, 0755);
			$toTiny = _fn_resize_image($thumbPath, $tinyPath, $tinySize[0], $tinySize[1]);
			if ($toTiny) {
				chmod($tinyPath, 0755);
				$imgUpRtn = true;
				$imgUpDes = ',並成功上傳圖像且製作縮圖成功';
				$newUpPhoto = (defined('ADMIN_URL') ? ADMIN_URL : '../') . 'uploadFiles/' . $cleanSub . '_thumb.jpg';
			}
		}
	}
	return array('imgUpRtn' => $imgUpRtn, 'imgUpDes' => $imgUpDes, 'newUpPhoto' => $newUpPhoto);
}
//********************************* 會員等級計算 ********************************//
function _fn_mblevel_status($mbLevel = 0, $pointIN = 0)
{
	if (empty($mbLevel)) {
		return false;
	}
	$geJS = _fn_getCachedJsonData(dirname(__DIR__) . "/jsonFiles/member.json");
	$needUpdate = 0;
	$newLevel = $mbLevel;
	$nextIDX = $mbLevel < 5 ? intval($mbLevel + 1) : 5;
	$newLvlObj = $geJS['levels'][$mbLevel];
	$nextLvlObj = $geJS['levels'][$nextIDX];
	foreach ($geJS['levels'] as $key => $value) {
		if ($pointIN >= intval($value['min']) && $pointIN <= intval($value['max'])) {
			if ($mbLevel != $key) {
				$needUpdate = 1;
				$newLevel = $key;
				$newLvlObj = $value;
				$nextIDX = $key < 5 ? intval($key + 1) : 5;
				$nextLvlObj = $geJS['levels'][$nextIDX];
				break;
			}
		}
		continue;
	}
	return array('mbLevel' => $mbLevel, 'newLevel' => $newLevel, 'pointIN' => $pointIN, 'newLvlObj' => $newLvlObj, 'nextLvlObj' => $nextLvlObj, 'needUpdate' => $needUpdate);
}
//********************************* 應答室內容篩檢 ********************************//
function _fn_message_filter($message = '')
{
	$passThu = 1;
	$count = 0;
	$preArr = array(
		'請問一下',
		'請問你',
		'請問您',
		'請問',
		'請教一下',
		'請教你',
		'請教您',
		'請教',
		'你好',
		'您好',
		'hello',
		'hi',
		'求助一下',
		'求助',
		'幫忙一下',
		'幫幫忙',
		'幫忙',
		'請幫忙一下',
		'請幫幫忙',
		'請幫忙'
	);
	$postArr = array(
		'請給我',
		'為何',
		'為什麼',
		'是什麼',
		'是啥',
		'什麼是',
		'什麼叫做',
		'什麼叫',
		'什麼又是',
		'什麼又叫做',
		'什麼又叫',
		'是不是就是',
		'是不是',
		'代表什麼',
		'表示什麼',
		'意思是什麼',
		'的說明',
		'操作',
		'進行',
		'執行',
		'還有',
		'另外',
		'除此之外',
		'除了這個',
		' '
	);
	if ($passThu == 1) {
		$message = str_replace([',', '，', '。', '；', ';', '、'], '｜', $message);

		$char = "，。、！？：；﹑•＂…‘’“”〝〞∕¦‖—　〈〉﹞﹝「」‹›〖〗】【»«』『〕〔》《﹐¸﹕︰﹔！¡？¿﹖﹌﹏﹋＇´ˊˋ―﹫︳︴¯＿￣﹢﹦﹤‐­˜﹟﹩﹠﹪﹡﹨﹍﹉﹎﹊ˇ︵︶︷︸︹︿﹀︺︽︾ˉ﹁﹂﹃﹄︻︼（）";
		$pattern = array(
			"/[[:punct:]]/i", //英文標點符號
			'/[' . $char . ']/u', //中文標點符號
			'/[ ]{2,}/'
		);
		$message = preg_replace($pattern, '', $message);
		$message = strtolower($message);
		$messSplit = explode('｜', $message);
		$messSplit = array_values(array_filter($messSplit));
		$count = count($messSplit);
		if ($count == 1) {
			$getIDX = array_search($messSplit[0], $preArr);
			if ($getIDX > -1) {
				//$message = $preArr[$getIDX];
				//$passThu = 0;
				return array($preArr[$getIDX]);
			}
		}
	}

	if ($passThu == 1) {
		$message = str_replace(array_merge($preArr, $postArr), '', $message);
		$messSplit = explode('｜', $message);
		$messSplit = array_values(array_filter($messSplit));
		if ($count > 0 && $count <= 5) {
			return $messSplit;
		}
	}
	return array();
}

//************************************ ****************************************//
//********************************* 字串處理函式 ********************************//
//************************************ ****************************************//
function _fn_replace_unicode_esc($match = array())
{
	return mb_convert_encoding(pack('H*', $match[1]), 'UTF-8', 'UCS-2BE');
}
//轉換 unicode 為正常符號
function _fn_unicode_decode($str = '')
{
	return preg_replace_callback('/\\\\u([0-9a-f]{4})/i', '_fn_replace_unicode_esc', $str);
}
//UTF8字串顯示限制 ([原始字串],[顯示字數],[尾端加註...])
function _FUN_UTF8_TEXTCUT($sourceSTR = '', $cutLEN = 0, $appenD = false)
{
	$returnSTR = '';
	$i = 0;
	$n = 0;
	$stringLEN = strlen($sourceSTR); //字符串的字節數
	while (($n < $cutLEN) && ($i <= $stringLEN)) { //001
		$tempSTR = substr($sourceSTR, $i, 1);
		$ascNUM = Ord($tempSTR); //得到字符串中第$i位字符的ascii碼
		if ($ascNUM >= 224) { //如果ASCII位高與224，
			$returnSTR .= substr($sourceSTR, $i, 3); //根據UTF-8編碼規範，將3個連續的字符計為單個字符
			$i = $i + 3; //實際Byte計為3
			$n++; //字串長度計
		} elseif ($ascNUM >= 192) { //如果ASCII位高與192，
			$returnSTR .= substr($sourceSTR, $i, 2); //根據UTF-8編碼規範，將2個連續的字符計為單個字符
			$i = $i + 2; //實際Byte計為2
			$n++; //字串長度計1
		} elseif ($ascNUM >= 65 && $ascNUM <= 90) { //如果是大寫字母，
			$returnSTR .= substr($sourceSTR, $i, 1);
			$i = $i + 1; //實際的Byte數仍計1個
			$n = $n + 0.75; //但考慮整體美觀，大寫字母計成0.75個高位字符
		} else { //其他情況下，包括小寫字母和半角標點符號，
			$returnSTR .= substr($sourceSTR, $i, 1);
			$i = $i + 1; //實際的Byte數計1個
			$n = $n + 0.5; //小寫字母和半角標點等與半個高位字符寬...
		}
	} //001
	if ($appenD == true && $stringLEN > $cutLEN) $returnSTR .= "…"; //超過長度時在尾處加上省略號
	return $returnSTR;
}
//UTF8字串分行顯示 ([原始字串],[顯示字數],[顯示行數],[尾端加註...])
function _FUN_UTF8_LINESTR($sourceSTR = '', $cutLEN = 0, $lineNUM = 0, $appenD = false)
{
	$returnSTR = '';
	$aRR = array();
	$i = 0;
	$n = 0;
	$l = 1;
	$stringLEN = strlen($sourceSTR); //字符串的字節數
	while ($i <= $stringLEN) { //001
		$tempSTR = substr($sourceSTR, $i, 1);
		$ascNUM = Ord($tempSTR); //得到字符串中第$i位字符的ascii碼
		if ($ascNUM >= 224) { //如果ASCII位高與224，
			$returnSTR .= substr($sourceSTR, $i, 3); //根據UTF-8編碼規範，將3個連續的字符計為單個字符
			$i = $i + 3; //實際Byte計為3
			$n++; //字串長度計1
		} elseif ($ascNUM >= 192) { //如果ASCII位高與192，
			$returnSTR .= substr($sourceSTR, $i, 2); //根據UTF-8編碼規範，將2個連續的字符計為單個字符
			$i = $i + 2; //實際Byte計為2
			$n++; //字串長度計1
		} elseif ($ascNUM >= 65 && $ascNUM <= 90) { //如果是大寫字母
			$returnSTR .= substr($sourceSTR, $i, 1);
			$i = $i + 1; //實際的Byte數仍計1個
			$n++; //但考慮整體美觀，大寫字母計成一個高位字符
		} else { //其他情況下，包括小寫字母和半角標點符號，
			$returnSTR .= substr($sourceSTR, $i, 1);
			$i = $i + 1; //實際的Byte數計1個
			$n = $n + 0.5; //小寫字母和半角標點等與半個高位字符寬...
		}
		if ($n == $cutLEN || $i == $stringLEN) {
			if ($l == $lineNUM && $appenD == true) $returnSTR .= '...';
			array_push($aRR, $returnSTR);
			if ($l == $lineNUM) break;
			else {
				$returnSTR = '';
				$l++;
				$n = 0;
			}
		}
	} //001
	return $aRR;
}
function func_stripewhite($stR = '')
{
	return preg_replace("/\s+/", "", $stR);
}
//去除標點符號
function _fn_str_removepunc($str = '')
{
	$str = str_replace([',', '、', '|', '.', '(', ')', '[', ']', '。', ':', '~', '「', '」', '‧'], '', $str); //「-」另外處理，因為當為英文單字中的「-」時則必須保留
	return $str;
}
//全形字轉半形字用
function _fn_str_f2h($str = '')
{
	//全形英數字及符號
	$f = array("　", "０", "１", "２", "３", "４", "５", "６", "７", "８", "９", "Ａ", "Ｂ", "Ｃ", "Ｄ", "Ｅ", "Ｆ", "Ｇ", "Ｈ", "Ｉ", "Ｊ", "Ｋ", "Ｌ", "Ｍ", "Ｎ", "Ｏ", "Ｐ", "Ｑ", "Ｒ", "Ｓ", "Ｔ", "Ｕ", "Ｖ", "Ｗ", "Ｘ", "Ｙ", "Ｚ", "ａ", "ｂ", "ｃ", "ｄ", "ｅ", "ｆ", "ｇ", "ｈ", "ｉ", "ｊ", "ｋ", "ｌ", "ｍ", "ｎ", "ｏ", "ｐ", "ｑ", "ｒ", "ｓ", "ｔ", "ｕ", "ｖ", "ｗ", "ｘ", "ｙ", "ｚ", "～", "！", "＠", "＃", "＄", "％", "＾", "＆", "＊", "（", "）", "＿", "＋", "｜", "‘", "－", "＝", "＼", "｛", "｝", "〔", "〕", "：", "”", "；", "’", "＜", "＞", "？", "，", "．", "／");
	//半形英數字及符號
	$h = array(" ", "0", "1", "2", "3", "4", "5", "6", "7", "8", "9", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z", "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "~", "!", "@", "#", "\$", "%", "^", "&", "*", "(", ")", "_", "+", "|", "`", "-", "=", "\\\\", "{", "}", "[", "]", ":", "\"", ";", "'", "<", ">", "?", ",", ".", "/"); //注意"\\\\"為四條
	return str_replace($f, $h, $str);
}
//羅馬數字修正
function _fn_str_letter2rom($str = '')
{
	$str = str_replace(['VIII', 'III'], ['Ⅷ', 'Ⅲ'], $str);
	$str = str_replace(['VII', 'II'], ['Ⅶ', 'Ⅱ'], $str);
	if (preg_match('/\W^\-|\s(VI)\W^\-|\s/', $str)) {
		$str = str_replace('VI', 'Ⅵ', $str);
	}
	if (preg_match('/\W^\-|\s(IV)\W^\-|\s/', $str)) {
		$str = str_replace('IV', 'Ⅳ', $str);
	}
	if (preg_match('/\W^\-|\s(IX)\W^\-|\s/', $str)) {
		$str = str_replace('IX', 'Ⅸ', $str);
	}
	if (preg_match('/\W^\-|\s(I)\W^\-|\s/', $str)) {
		$str = str_replace('I', 'Ⅰ', $str);
	}
	if (preg_match('/\W^\-|\s(V)\W^\-|\s/', $str)) {
		$str = str_replace('V', 'Ⅴ', $str);
	}
	if (preg_match('/\W^\-|\s(IX)\W^\-|\s/', $str)) {
		$str = str_replace('X', 'Ⅹ', $str);
	}
	return $str;
}
//
function _fn_str_extifexist($arr = null)
{
	$str = implode(",", $arr);
	$rtn = preg_match('/大樓|華廈|別墅|透天|公寓|座|棟|區|特區|樂章|篇|樓/i', $str);
	return $rtn;
}
//英文小寫轉大寫
function _fn_str_min2maj($str = '')
{
	$min = array("a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z");
	$maj = array("A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z");
	return str_replace($min, $maj, $str);
}
//英文大寫轉小寫
function _fn_str_maj2min($str = '')
{
	$maj = array("A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z");
	$min = array("a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z");
	return str_replace($maj, $min, $str);
}

//全形數字符號轉半形數字符號
function _fn_num_2sect($str = '')
{
	//全形英數字及符號
	$f = array("1", "2", "3", "4", "5", "6", "7", "8", "9", "10", "11", "12", "13", "14", "15", "16", "17", "18", "19", "20", "21", "22", "23", "24", "25");
	//半形英數字及符號
	$h = array("一", "二", "三", "四", "五", "六", "七", "八", "九", "十", "十一", "十二", "十三", "十四", "十五", "十六", "十七", "十八", "十九", "二十", "二十一", "二十二", "二十三", "二十四", "二十五");
	return str_replace($f, $h, $str);
}
//中文數字轉阿拉伯數字
function _fn_num_b2h($str = '')
{
	$len = mb_strlen($str);
	//全形英數字及符號
	$f = array("〇", "一", "二", "三", "四", "五", "六", "七", "八", "九", "十", "Ⅰ", "Ⅱ", "Ⅲ", "Ⅳ", "Ⅴ", "Ⅵ", "Ⅶ", "Ⅷ", "Ⅸ", "Ⅹ");
	//半形英數字及符號
	$h = array("0", "1", "2", "3", "4", "5", "6", "7", "8", "9", "10", "1", "2", "3", "4", "5", "6", "7", "8", "9", "10");
	if ($len == 1) {
		return str_replace($f, $h, $str);
	} else if ($len == 2) {
		if (mb_substr($str, 0, 1) == "十") {
			$h[10] = "1";
			return str_replace($f, $h, $str);
		} else {
			$h[10] = "0";
			return str_replace($f, $h, $str);
		}
	} else {
		$h[10] = "";
		return str_replace($f, $h, $str);
	}
}
//英文小寫轉大寫
function _fn_key_yq2fh($str = '')
{
	$yq = array("manage_cost", "all_house_num", "ratio", "jbrate", "purpose_str", "purpose_other2", "structural_engine", "completion_date", "floor", "build", "layout", "meeting_address", "base_area_num", "land_division", "park_rate", "direction_rule", "all_park_num", "facility", "manage_committee", "property_company", "lend_rate", "price", "total_price", "park_price", "shop_price", "deal_time", "build_remark", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z");
	$fh = array("bc_mfee", "bc_totalnum", "bc_parkratio", "bc_coverage", "bc_type", "bc_usefor", "bc_structure", "bc_date", "bc_floor", "bc_building", "bc_plan", "bc_meetadd", "bc_area", "bc_zoning", "bc_parkratio", "bc_direction", "bc_parknum", "bc_inpublic", "bc_rmc", "bc_pmc", "bc_loan", "bc_unitprice", "bc_totalprice", "bc_pprice", "bc_sprice", "bc_date", "bc_des", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z");
	return str_replace($yq, $fh, $str);
}
//阿拉伯數字轉中文數字(運算數值)
function numToWord($num = 0)
{
	if (!is_numeric($num)) return $num;
	$chiNum = array('零', '一', '二', '三', '四', '五', '六', '七', '八', '九');
	$chiUni = array('', '十', '百', '千', '萬', '億', '十', '百', '千');
	$chiStr = '';
	$num_str = (string)$num;
	$count = strlen($num_str);
	$last_flag = true;
	$zero_flag = true;
	$temp_num = null;
	$chiStr = '';
	if ($count == 2) {
		$temp_num = $num_str[0];
		$chiStr = $temp_num == 1 ? $chiUni[1] : $chiNum[$temp_num] . $chiUni[1];
		$temp_num = $num_str[1];
		$chiStr .= $temp_num == 0 ? '' : $chiNum[$temp_num];
	} else if ($count > 2) {
		$index = 0;
		for ($i = $count - 1; $i >= 0; $i--) {
			$temp_num = $num_str[$i];
			if ($temp_num == 0) {
				if (!$zero_flag && !$last_flag) {
					$chiStr = $chiNum[$temp_num] . $chiStr;
					$last_flag = true;
				}
			} else {
				$chiStr = $chiNum[$temp_num] . $chiUni[$index % 9] . $chiStr;
				$zero_flag = false;
				$last_flag = false;
			}
			$index++;
		}
	} else {
		$chiStr = $chiNum[$num_str[0]];
	}
	return $chiStr;
}
/**
 * 【純記憶體零資料庫依賴】動態變數替換函式
 * 支援傳入單一字串或任意多維關聯陣列（例如 ['title' => '...', 'body' => '...']）
 *
 * 範例 1：傳入單一字串
 *
 * $msg = _fn_replace_tpl_vars('親愛的 {{member_name}} 您好，您已獲得 {{pts}} 點數！', [
 *  'member_name' => '林向光',
 *  'pts'         => 500
 * ]);
 * 結果：親愛的 林向光 您好，您已獲得 500 點數！
 *
 * 範例 2：直接傳入陣列（可同時替換主旨與內文）
 * $msg = _fn_replace_tpl_vars('親愛的 {{member_name}} 您好，您已獲得 {{pts}} 點數！', [
 *  'member_name' => '林向光',
 *  'pts'         => 500
 * ]);
 * 結果：親愛的 林向光 您好，您已獲得 500 點數！

 * @param string|array $target 含有 {{變數}} 的字串或陣列
 * @param array        $vars   替換變數對照表，如 ['member_name' => '林向光', 'pts' => 500]
 * @return string|array        回傳替換完成後的字串或陣列
 */
function _fn_replace_tpl_vars($target, $vars = array())
{
	$defaultVars = array(
		'date' => date('Y-m-d'),
		'time' => date('H:i'),
		'year' => date('Y')
	);
	$mergedVars = array_merge($defaultVars, (array)$vars);

	$search  = array();
	$replace = array();
	foreach ($mergedVars as $k => $v) {
		$cleanKey  = trim((string)$k, " \t\n\r\0\x0B{}");
		$search[]  = '{{' . $cleanKey . '}}';
		$replace[] = (string)$v;
	}

	if (is_array($target)) {
		foreach ($target as $key => $val) {
			if (is_string($val)) {
				$target[$key] = str_replace($search, $replace, $val);
			} elseif (is_array($val)) {
				$target[$key] = _fn_replace_tpl_vars($val, $mergedVars);
			}
		}
		return $target;
	}

	return str_replace($search, $replace, (string)$target);
}

/**
 * 依唯一調用代碼 (arti_keycode) 從資料庫讀取動態模板並替換 {{變數}}
 */
function _fn_render_article_tpl(string $keycode, $vars = array())
{
	$keycode = strtoupper(trim((string)$keycode));
	if ($keycode === '') return null;

	$tpl = DB->row("SELECT arti_title, arti_subscript, arti_body FROM fsl_articles WHERE UPPER(arti_keycode) = ? AND arti_status = 1 LIMIT 1", array($keycode));
	if (!$tpl) return null;

	return _fn_replace_tpl_vars(array(
		'title'     => (string)($tpl['arti_title'] ?? ''),
		'subscript' => (string)($tpl['arti_subscript'] ?? ''),
		'body'      => (string)($tpl['arti_body'] ?? '')
	), $vars);
}

//------------------------ 取得並生成 SQL Query 字串 -------------------------
function _fn_getQueryString($aRR = array(), $moDE = 'up')
{
	if (empty($aRR)) {
		return false;
	}
	$intoQuery = '';
	$valueQuery = '';
	$queryStr = '';
	foreach ($aRR as $key => $val) {
		if ($moDE == 'up') {
			$queryStr .= $key . "='" . $val . "',";
		} else {
			$intoQuery .= $key . ',';
			$valueQuery .= "'" . $val . "',";
		}
	}
	if ($moDE == 'up') {
		$queryStr = substr($queryStr, 0, -1);
		return $queryStr;
	} else {
		$intoQuery = substr($intoQuery, 0, -1);
		$valueQuery = substr($valueQuery, 0, -1);
		return array('intoQuery' => $intoQuery, 'valueQuery' => $valueQuery);
	}
}
//------------------------ 將字串隱藏（加「*」處理） -------------------------
function _fn_maskStringCustom($str = '')
{
	$len = mb_strlen($str, 'UTF-8');
	// 條件 1：長度小於等於 0，直接回傳空字串
	if ($len <= 0) {
		return '';
	}
	// 條件 2：長度等於 1，直接以「*」代替
	if ($len == 1) {
		return '*';
	}
	// 條件 3：長度等於 2，僅保留第一個字元，第二個字元變成「*」
	if ($len == 2) {
		return mb_substr($str, 0, 1, 'UTF-8') . '*';
	}
	// 條件 4：長度大於 2，保留首尾，其餘變成「*」
	$first = mb_substr($str, 0, 1, 'UTF-8');
	$last = mb_substr($str, -1, 1, 'UTF-8');
	$mask = str_repeat('*', $len - 2);
	return $first . $mask . $last;
}

/**
 * 透過系統內建雙層快取 (_fn_getCachedJsonData) 讀取操作紀錄樣板字典
 * (註：若 common.lib.php 位於 5sladmin/includeFiles/ 而 jsonFiles/ 位於 5sladmin/jsonFiles/，dirname(__DIR__) . '/jsonFiles/op_log_templates.json' 會精準指向 5sladmin/jsonFiles/op_log_templates.json；若 jsonFiles/ 位於網站根目錄，則改為 dirname(__DIR__, 2) . '/jsonFiles/op_log_templates.json' 即可。)
 */
function _fn_get_op_log_dict(): array
{
	$jsonPath = dirname(__DIR__) . '/jsonFiles/op_log_templates.json';
	return function_exists('_fn_getCachedJsonData') ? _fn_getCachedJsonData($jsonPath) : [];
}
/**
 * 寫入系統操作日誌至資料表 `fsl_op_logs`
 *
 * 自動依目前 Session 判斷操作者角色與 ID（後台管理員優先於前台會員，皆無則視為系統／訪客），
 * 亦支援透過 `$forceRole` 與 `$forceOpId` 強制指定操作者資訊。
 * 執行過程若發生任何例外（`Throwable`）會靜默捕捉並回傳 `false`，避免中斷主流程。
 *
 * 呼叫格式：
 * _fn_write_op_log(int $type, int $code, array $params = [], ?int $forceRole = null, ?int $forceOpId = null): bool
 *
 * 寫入欄位對應：
 * - `log_at`     : 當下時間（`Y-m-d H:i:s`）
 * - `op_role`    : 操作者角色代碼（`0` = 未登入訪客，`1` = 前台會員，`2` = 後台管理員，`9` = 系統排程）
 * - `op_id`      : 操作者 ID（角色為 `0` 或未提供 `$forceOpId` 時為 `0`）
 * - `log_type`   : 日誌模組／類型代碼
 * - `log_code`   : 操作事件代碼
 * - `log_params` : 參數陣列重新索引（`array_values`）後的 JSON 字串（`JSON_UNESCAPED_UNICODE`），空陣列存為 `null`，超過 250 字元會截斷
 * - `log_ip`     : 來源 IP（`$_SERVER['REMOTE_ADDR']`，不存在時為 `null`）
 *
 * @param int      $type      日誌類型／模組代碼（寫入 `log_type`）
 * @param int      $code      操作事件代碼（寫入 `log_code`）
 * @param array    $params    附帶參數陣列（選填，預設 `[]`；會轉成 JSON 陣列並限制最多 250 字元）
 * @param int|null $forceRole 強制指定操作者角色代碼（選填，預設 `null` 表示自動由 Session 判斷；`0` 系統／訪客、`1` 會員、`2` 管理員）
 * @param int|null $forceOpId 強制指定操作者 ID（選填，預設 `null`；僅在 `$forceRole !== null` 時生效，若為 `null` 則記為 `0`）
 *
 * @return bool 寫入成功回傳 `true`；發生任何錯誤或例外時回傳 `false`
 *
 * @example
 * 1. 自動偵測 Session 中的操作者（無額外參數）
 * _fn_write_op_log(1, 101);
 * 2. 帶入動態參數（鍵名會被 array_values 移除，依序存成 ["王小明", 42]）
 * _fn_write_op_log(2, 205, ['王小明', 42]);
 * 3. 登入前或排程任務中，強制指定角色與操作者 ID（例如會員 ID 88 登入成功）
 * _fn_write_op_log(1, 100, ['192.168.1.10'], 1, 88);
 */
function _fn_write_op_log(int $type, int $code, array $params = [], ?int $forceRole = null, ?int $forceOpId = null): bool
{
	try {
		if ($forceRole !== null) {
			$role = $forceRole;
			$opId = (int)($forceOpId ?? 0);
		} elseif (!empty($_SESSION['SESS_AD_ID'])) {
			$role = 2; // 後台管理員
			$opId = (int)$_SESSION['SESS_AD_ID'];
		} elseif (!empty($_SESSION['mbID']) || !empty($_SESSION['SESS_MB_ID']) || !empty($_SESSION['mb_id'])) {
			$role = 1; // 前台會員
			$opId = (int)($_SESSION['mbID'] ?? $_SESSION['SESS_MB_ID'] ?? $_SESSION['mb_id']);
		} else {
			$role = 0; // 系統排程 / 未登入訪客
			$opId = 0;
		}

		$paramJson = !empty($params) ? json_encode(array_values($params), JSON_UNESCAPED_UNICODE) : null;
		if ($paramJson !== null && mb_strlen($paramJson) > 250) {
			$paramJson = mb_substr($paramJson, 0, 250);
		}

		DB->insert('fsl_op_logs', [
			'log_at'     => date('Y-m-d H:i:s'),
			'op_role'    => $role,
			'op_id'      => $opId,
			'log_type'   => $type,
			'log_code'   => $code,
			'log_params' => $paramJson,
			'log_ip'     => $_SERVER['REMOTE_ADDR'] ?? null
		]);
		return true;
	} catch (Throwable $e) {
		return false;
	}
}
/**
 * 依據快取字典還原單筆操作紀錄的完整敘述、模組名稱與重要等級
 */
function _fn_format_op_log_row(int $type, int $code, string $operatorLabel, ?string $paramJson): array
{
	$dict     = _fn_get_op_log_dict();
	$typeNode = $dict[(string)$type] ?? null;
	$codeNode = $typeNode['codes'][(string)$code] ?? null;

	$typeName   = $typeNode['name'] ?? "分類 #{$type}";
	$moduleName = $codeNode['module'] ?? "代碼 #{$code}";
	$level      = (int)($codeNode['level'] ?? 1);
	$template   = $codeNode['tpl'] ?? "操作者 {{operator}} 執行了動作 ({$type}-{$code})。";

	$text = str_replace('{{operator}}', $operatorLabel, $template);
	$arr  = $paramJson ? (json_decode($paramJson, true) ?: []) : [];
	foreach ($arr as $idx => $val) {
		$text = str_replace('{{array' . ($idx + 1) . '}}', (string)$val, $text);
	}
	$text = preg_replace('/\{\{array\d+\}\}/', '—', $text);

	return [
		'type_name'   => $typeName,
		'module_name' => $moduleName,
		'level'       => $level,
		'text'        => $text
	];
}


//************************************ ****************************************//
//******************************** 時間軸操作函式 *******************************//
//************************************ ****************************************//
//----------------- 取得日期區間內的日期陣列（以日期為單位） ----------------------
function _fn_getDateFromRange($startdate = '', $enddate = '')
{
	$stimestamp = strtotime($startdate);
	$etimestamp = strtotime($enddate);
	// 計算日期段內有多少天
	$days = ($etimestamp - $stimestamp) / 86400 + 1;
	// 保存每天日期
	$date = array();
	for ($i = 0; $i < $days; $i++) {
		//$date[] = date('Y-m-d', $stimestamp + (86400 * $i));
		$nowStamp = $stimestamp + (86400 * $i);
		$date[] = array(
			'year' => date('Y', $nowStamp),
			'month' => date('m', $nowStamp),
			'day' => date('d', $nowStamp),
			'week' => date('w', $nowStamp)
		);
	}
	return $date;
}
/**
 * 計算文章建立至今過了多少小時（保留一位小數）
 * 
 * @param string|null $created_at 文章建立時間 (格式: yyyy-mm-dd hh:mm:ss)
 * @return string 回傳格式化後的字串（例如: "5.3 小時前"）
 */
function _fn_hours_passed(?string $created_at): string
{
	// 1. 檢查是否為空值
	if (empty($created_at)) {
		return false;
	}
	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $created_at)) {
		$created_at = $created_at . " 00:00:00";
	}

	// 2. 將字串轉為時間戳記
	$created_time = strtotime($created_at);

	// 如果解析失敗（非合法時間格式），防錯回傳
	if ($created_time === false) {
		//return '時間格式錯誤';
		return false;
	}

	// 3. 計算與當下的秒數差並轉為小時
	$passed_hours = (time() - $created_time) / 3600;

	// 4. 防止未來時間導致負數
	if ($passed_hours < 0) {
		$passed_hours = 0.0;
	}

	// 5. 格式化回傳
	return number_format($passed_hours, 1, '.', '');
}
//************************************ ****************************************//
//*************************** 人生第五季後備工作操作函式 **************************//
//************************************ ****************************************//
/**
 * 執行單一排程的多對象、多通路通知觸發引擎
 * 支援：1-會員個別發送 / 2-依課程群組學員發送 / 3-自選多位會員 / 4-關係管理者或講師發送
 * 通路：noti(站內通知) / email(電子郵件) / sms(簡訊佇列) / line(LINE推播佇列)
 */
/**
 * 執行單一排程的多對象、多通路通知觸發引擎
 * 支援：1-會員個別發送 / 2-依課程/梯次群組學員發送 / 3-自選多位會員 / 4-關係管理者或講師發送
 * 通路：noti(站內通知) / email(電子郵件) / sms(簡訊佇列) / line(LINE推播佇列)
 * 同時支援 `eq_batch_key`（由 test_email.php 或群發工具建立的 Email 佇列批次結案同步）
 *
 * @param int $schID 排程主鍵 ID (fsl_schedules.sch_id)
 * @return string    執行結果摘要訊息
 */
function _fn_execute_single_schedule($schID)
{
    $sch = DB->row("SELECT * FROM fsl_schedules WHERE sch_id = ?", [(int)$schID]);
    if (!$sch) {
        return '找不到指定排程';
    }

    // 確保載入新版郵件函式庫
    $emailInc = __DIR__ . '/email.inc.php';
    if (!function_exists('_fn_email_sending') && is_file($emailInc)) {
        require_once $emailInc;
    }

    // ---------------------------------------------------------------------
    // 情況 A：此排程為「預先寫入 fsl_email_queue 的群發批次」(帶 eq_batch_key 或 batch:eq_...)
    // ---------------------------------------------------------------------
    $batchKey = trim((string)($sch['eq_batch_key'] ?? ''));
    if ($batchKey === '' && strpos((string)($sch['sch_target_ids'] ?? ''), 'batch:') === 0) {
        $batchKey = substr((string)$sch['sch_target_ids'], 6);
    }

    if ($batchKey !== '') {
        $statRows = DB->query(
            "SELECT eq_status, COUNT(*) AS cnt FROM fsl_email_queue WHERE eq_batch_key = ? GROUP BY eq_status",
            [$batchKey]
        ) ?: [];

        $counts = [0 => 0, 1 => 0, 2 => 0, 9 => 0];
        foreach ($statRows as $sr) {
            $counts[(int)$sr['eq_status']] = (int)$sr['cnt'];
        }

        // 若仍有待發送(0)或發送中(1)的信件，暫不結案，留待 _fn_email_queue_worker() 繼續消化
        if (($counts[0] + $counts[1]) > 0) {
            return "排程 #{$schID}（批次 {$batchKey}）佇列消化中：待發 {$counts[0]}、已發 {$counts[2]}、失敗 {$counts[9]}";
        }

        $finalStatus = ($counts[9] > 0) ? 2 : 1;
        $summary     = "Email 佇列批次完成（{$batchKey}）：成功 {$counts[2]} 筆，失敗 {$counts[9]} 筆";

        DB->update('fsl_schedules', [
            'sch_exec_status' => $finalStatus,
            'sch_executed_at' => date('Y-m-d H:i:s'),
            'sch_exec_result' => $summary
        ], ['sch_id' => (int)$sch['sch_id']]);

        // 清理該批次位於 tmp_mail/ 的暫存附件
        $attRow = DB->row("SELECT eq_attachments_json FROM fsl_email_queue WHERE eq_batch_key = ? AND eq_attachments_json IS NOT NULL LIMIT 1", [$batchKey]);
        if (!empty($attRow['eq_attachments_json'])) {
            $atts = json_decode($attRow['eq_attachments_json'], true);
            if (is_array($atts)) {
                foreach ($atts as $a) {
                    $p = (string)($a['path'] ?? '');
                    if ($p !== '' && strpos(str_replace('\\', '/', $p), '/uploadFiles/tmp_mail/') !== false && is_file($p)) {
                        @unlink($p);
                    }
                }
            }
        }

        return "排程 #{$schID} 已結案：{$summary}";
    }

    // ---------------------------------------------------------------------
    // 情況 B：一般日曆 / 課程條件觸發排程（多對象、多通路即時派發）
    // ---------------------------------------------------------------------
    $targetType = (int)$sch['sch_target_type'];
    $targetIds  = array_filter(array_map('intval', explode(',', (string)($sch['sch_target_ids'] ?? ''))));
    $channels   = array_filter(array_map('trim', explode(',', (string)($sch['sch_channels'] ?? 'noti'))));
    $sessId     = (int)($sch['cses_id'] ?? 0);

    // 1. 解析接收者清單：['type' => 1(會員)|2(管理者/講師), 'id' => ..., 'name' => ..., 'email' => ..., 'phone' => ...]
    $recipients = [];

    if ($targetType === 1 || $targetType === 3) {
        // 1-會員個別發送 / 3-自選多位會員
        if (!empty($targetIds)) {
            $inList = implode(',', $targetIds);
            $mRows  = DB->query("SELECT mb_id, mb_name, mb_email, mb_cellphone FROM fsl_members WHERE mb_id IN ({$inList}) AND mb_status = 1");
            if (is_array($mRows)) {
                foreach ($mRows as $m) {
                    $recipients[] = [
                        'type'  => 1,
                        'id'    => (int)$m['mb_id'],
                        'name'  => _fn_safe_dec_name($m['mb_name']),
                        'email' => _fn_safe_dec_name($m['mb_email']),
                        'phone' => _fn_safe_dec_name($m['mb_cellphone'])
                    ];
                }
            }
        }
    } elseif ($targetType === 2) {
        // 2-依群組（優先依特定梯次 cses_id 撈取，否則依課程 course_id 撈取已報名付費學員）
        if ($sessId > 0) {
            $eRows = DB->query("
                SELECT DISTINCT m.mb_id, m.mb_name, m.mb_email, m.mb_cellphone
                FROM fsl_course_enrolls e
                INNER JOIN fsl_members m ON e.mb_id = m.mb_id
                WHERE e.sess_id = ? AND e.enr_pay_status IN (1, 2) AND e.enr_status IN (1, 2, 3) AND m.mb_status = 1
            ", [$sessId]);
        } elseif (!empty($targetIds)) {
            $inList = implode(',', $targetIds);
            $eRows  = DB->query("
                SELECT DISTINCT m.mb_id, m.mb_name, m.mb_email, m.mb_cellphone
                FROM fsl_course_enrolls e
                INNER JOIN fsl_members m ON e.mb_id = m.mb_id
                WHERE e.course_id IN ({$inList}) AND e.enr_pay_status IN (1, 2) AND e.enr_status IN (1, 2, 3) AND m.mb_status = 1
            ");
        } else {
            $eRows = [];
        }

        if (is_array($eRows)) {
            foreach ($eRows as $m) {
                $recipients[] = [
                    'type'  => 1,
                    'id'    => (int)$m['mb_id'],
                    'name'  => _fn_safe_dec_name($m['mb_name']),
                    'email' => _fn_safe_dec_name($m['mb_email']),
                    'phone' => _fn_safe_dec_name($m['mb_cellphone'])
                ];
            }
        }
    } elseif ($targetType === 4) {
        // 4-關係管理者或講師發送 (fsl_administrator)
        if (!empty($targetIds)) {
            $inList = implode(',', $targetIds);
            $aRows  = DB->query("SELECT ad_id, ad_name, ad_email FROM fsl_administrator WHERE ad_id IN ({$inList}) AND ad_status = 1");
            if (is_array($aRows)) {
                foreach ($aRows as $a) {
                    $recipients[] = [
                        'type'  => 2,
                        'id'    => (int)$a['ad_id'],
                        'name'  => $a['ad_name'],
                        'email' => $a['ad_email'] ?? '',
                        'phone' => ''
                    ];
                }
            }
        }
    }

    // 2. 取得課程名稱（供變數替換）
    $courseTitle = '';
    if (!empty($sch['course_id'])) {
        $courseTitle = (string)DB->single("SELECT course_title FROM fsl_courses WHERE course_id = ?", [(int)$sch['course_id']]);
    }

    // 3. 取得通知/郵件基礎模板（優先透過 _fn_email_resolve_template_keycode 讀取 arti_keycode，否則用 sch_msg_title / sch_msg_body）
    $baseTitle = (string)($sch['sch_msg_title'] ?? $sch['sch_title']);
    $baseBody  = (string)($sch['sch_msg_body'] ?? '');
    if (!empty($sch['arti_keycode'])) {
        if (function_exists('_fn_email_resolve_template_keycode')) {
            $tplRes = _fn_email_resolve_template_keycode($baseTitle, (string)$sch['arti_keycode']);
            if ($tplRes['matched']) {
                $baseTitle = $tplRes['subject'];
                $baseBody  = $tplRes['body'];
            }
        } else {
            $tplRow = DB->row("SELECT arti_title, arti_body FROM fsl_articles WHERE UPPER(arti_keycode) = ? AND arti_status = 1 LIMIT 1", [strtoupper($sch['arti_keycode'])]);
            if ($tplRow) {
                $baseTitle = $tplRow['arti_title'];
                $baseBody  = $tplRow['arti_body'];
            }
        }
    }

    // 4. 透過 JSON 動態變數引擎批次解析個人化欄位（支援 email_vars_schema.json 新欄位）
    $resolvedVarsByEmail = [];
    if (function_exists('_fn_email_resolve_dynamic_vars')) {
        $rcptMapForVars = [];
        foreach ($recipients as $rcp) {
            if (!empty($rcp['email']) && filter_var($rcp['email'], FILTER_VALIDATE_EMAIL)) {
                $rcptMapForVars[strtolower($rcp['email'])] = [
                    'email'      => $rcp['email'],
                    'name'       => $rcp['name'] ?: '貴賓',
                    'source'     => '排程#' . $schID,
                    'mb_id'      => ($rcp['type'] === 1) ? (int)$rcp['id'] : 0,
                    'level_name' => '會員'
                ];
            }
        }
        if (!empty($rcptMapForVars)) {
            $built = _fn_email_resolve_dynamic_vars(
                $baseTitle,
                $baseBody,
                $rcptMapForVars,
                ['sess_id' => $sessId],
                ['url' => 'https://www.5seasonlife.com/']
            );
            foreach ($built['setTo'] as $idx => $toPair) {
                $mailKey = strtolower($toPair[0]);
                $repVals = $built['replaceARR'][$idx] ?? [];
                $resolvedVarsByEmail[$mailKey] = [
                    'subject' => str_replace($built['customMarkers'], $built['customReplaces'], str_replace($built['markerARR'], $repVals, $baseTitle)),
                    'body'    => str_replace($built['customMarkers'], $built['customReplaces'], str_replace($built['markerARR'], $repVals, $baseBody))
                ];
            }
        }
    }

    // 5. 逐一針對每位接收者與每個通路執行派發
    $okCount   = 0;
    $failCount = 0;
    $nowStr    = date('Y-m-d H:i:s');

    foreach ($recipients as $rcp) {
        $vars = [
            'member_name'  => $rcp['name'],
            'member_email' => $rcp['email'],
            'course_title' => $courseTitle,
            'date'         => substr($sch['sch_start_at'], 0, 10),
            'url'          => 'https://www.5seasonlife.com/'
        ];

        $fallbackRendered = function_exists('_fn_replace_tpl_vars')
            ? _fn_replace_tpl_vars(['title' => $baseTitle, 'body' => $baseBody], $vars)
            : ['title' => $baseTitle, 'body' => $baseBody];

        $mailKey  = strtolower((string)($rcp['email'] ?? ''));
        $curTitle = $resolvedVarsByEmail[$mailKey]['subject'] ?? $fallbackRendered['title'];
        $curBody  = $resolvedVarsByEmail[$mailKey]['body'] ?? $fallbackRendered['body'];

        foreach ($channels as $ch) {
            $sendStatus = 1;
            $sendNote   = '發送成功';

            if ($ch === 'noti') {
                if ($rcp['type'] === 1) {
                    DB->insert('fsl_notifications', [
                        'mb_id'       => $rcp['id'],
                        'no_category' => 1,
                        'no_title'    => $curTitle,
                        'no_content'  => strip_tags($curBody)
                    ]);
                    $okCount++;
                } else {
                    $sendNote = '管理者/講師僅透過外部信箱或通訊通知';
                }
            } elseif ($ch === 'email') {
                if (!empty($rcp['email']) && filter_var($rcp['email'], FILTER_VALIDATE_EMAIL)) {
                    if (function_exists('_fn_email_sending')) {
                        $res = _fn_email_sending(
                            $curTitle,
                            $curBody,
                            [[$rcp['email'], $rcp['name']]],
                            [], [], [], [], [],
                            ['return_detail' => true]
                        );
                        if (is_array($res) && !empty($res['ok'])) {
                            $sendStatus = 1;
                            $sendNote   = ($res['mode'] === 'queue')
                                ? ('Email 已排入佇列 (' . ($res['batch_key'] ?? '') . ')')
                                : 'Email 寄送成功';
                            $okCount++;
                        } else {
                            $sendStatus = 0;
                            $errDetail  = is_array($res) ? ($res['failed'][0]['error'] ?? $res['msg'] ?? 'SMTP 寄送失敗') : 'SMTP 寄送失敗';
                            $sendNote   = mb_substr((string)$errDetail, 0, 240, 'UTF-8');
                            $failCount++;
                        }
                    } else {
                        $sendStatus = 0;
                        $sendNote   = '尚未載入 email.inc.php 發信函式庫';
                        $failCount++;
                    }
                } else {
                    $sendStatus = 0;
                    $sendNote   = '缺少有效 Email 信箱';
                    $failCount++;
                }
            } elseif ($ch === 'sms') {
                // 預留手機簡訊閘道串接介面 (如三竹 / Twilio)
                $sendStatus = 2;
                $sendNote   = '已寫入簡訊發送佇列（預留閘道接口，手機：' . ($rcp['phone'] ?: '未填') . '）';
                $okCount++;
            } elseif ($ch === 'line') {
                // 預留 LINE Messaging API Push 推播介面
                $sendStatus = 2;
                $sendNote   = '已寫入 LINE 官方推播佇列（預留 Messaging API 接口）';
                $okCount++;
            }

            DB->insert('fsl_schedule_logs', [
                'sch_id'         => (int)$sch['sch_id'],
                'recipient_type' => $rcp['type'],
                'recipient_id'   => $rcp['id'],
                'channel'        => $ch,
                'send_status'    => $sendStatus,
                'send_note'      => $sendNote
            ]);
        }
    }

    $execStatus = ($failCount > 0) ? 2 : 1;
    $summary    = "目標 " . count($recipients) . " 位對象，成功 {$okCount} 筆，失敗 {$failCount} 筆";

    DB->update('fsl_schedules', [
        'sch_exec_status' => $execStatus,
        'sch_executed_at' => $nowStr,
        'sch_exec_result' => $summary
    ], ['sch_id' => (int)$sch['sch_id']]);

    return "排程執行完畢：{$summary}";
}

/**
 * 依據開課起始日、每週上課日與總堂數，推算完整課程堂次時間表與日曆週期規則
 *
 * 適用場景：後台排程日曆同步、課程梯次結訓日計算、學員點名表產生、每堂課前自動提醒排程
 *
 * @param string      $startDate   開課起始日期 (YYYY-MM-DD)，若當日非上課日會自動順延至最近一個符合的星期幾
 * @param string|null $startTime   上課開始時間 (HH:mm 或 HH:mm:ss)，預設 '09:00'
 * @param string|null $onWeek      每週上課日，逗號分隔數字 (0=週日, 1=週一 ... 6=週六)，例如 '2,4'；留空則自動抓取起始日之星期幾
 * @param int|null    $lessonCnt   課程總堂數，預設 1
 * @param int|null    $durationMin 單堂課時長（分鐘），預設 60（最低 15 分鐘）
 * @return array{
 *   first: array{lesson_no: int, date: string, start_at: string, end_at: string},
 *   endDate: string,
 *   recurrence: array|null,
 *   sessions: array<int, array{lesson_no: int, date: string, start_at: string, end_at: string}>
 * }
 *
 * @example 範例一：取得結訓日期與逐堂上課明細（適用於課程管理、點名簽到表）
 * $plan = _fn_calc_course_schedule('2026-12-01', '19:00', '2,4', 8, 120);
 * echo $plan['first']['start_at']; // 輸出首堂精準時間：'2026-12-01 19:00:00'
 * echo $plan['endDate'];           // 輸出最後一堂結訓日：'2026-12-24'
 * foreach ($plan['sessions'] as $les) {
 *   // 依序走訪第 1 ~ 8 堂：$les['lesson_no'], $les['date'], $les['start_at'], $les['end_at']
 * }
 *
 * @example 範例二：產生 bs-calendar 週期展開規則（適用於日曆排程同步）
 * $plan = _fn_calc_course_schedule($ss['sess_startdate'], $ss['sess_starttime'], $ss['sess_onweek'], $ss['sess_lesson'], $ss['sess_duration']);
 * // 單堂課時 $plan['recurrence'] 為 null；多堂課時自動回傳 ['frequency' => 'weekly', 'interval' => 1, 'daysOfWeek' =>, 'count' => 8]
 */

function _fn_calc_course_schedule($startDate, $startTime = '09:00', $onWeek = '', $lessonCnt = 1, $durationMin = 60)
{
	$tStr      = !empty($startTime) ? substr(trim($startTime), 0, 5) . ':00' : '09:00:00';
	$durMin    = max(15, (int)$durationMin);
	$lessonCnt = max(1, (int)$lessonCnt);
	$daysArr   = array_values(array_filter(array_map('trim', explode(',', (string)$onWeek)), fn($d) => $d !== '' && is_numeric($d)));
	$daysOfWk  = array_map('intval', $daysArr);
	if (empty($daysOfWk)) $daysOfWk = [(int)date('w', strtotime($startDate))];
	sort($daysOfWk);

	$recurrence = ($lessonCnt > 1) ? [
		'frequency' => 'weekly',
		'interval' => 1,
		'daysOfWeek' => $daysOfWk,
		'count' => $lessonCnt
	] : null;
	$sessions = [];
	$curTs    = strtotime($startDate);
	$guard    = 0;
	while (count($sessions) < $lessonCnt && $guard < 1000) {
		if (in_array((int)date('w', $curTs), $daysOfWk, true)) {
			$dStr  = date('Y-m-d', $curTs);
			$sAt   = $dStr . ' ' . $tStr;
			$eAt   = date('Y-m-d H:i:s', strtotime($sAt . " +{$durMin} minutes"));
			$sessions[] = ['lesson_no' => count($sessions) + 1, 'date' => $dStr, 'start_at' => $sAt, 'end_at' => $eAt];
		}
		$curTs = strtotime('+1 day', $curTs);
		$guard++;
	}
	$first = $sessions[0] ?? ['date' => $startDate, 'start_at' => "$startDate $tStr", 'end_at' => date('Y-m-d H:i:s', strtotime("$startDate $tStr +{$durMin} minutes"))];
	$last  = end($sessions) ?: $first;
	return ['first' => $first, 'endDate' => $last['date'], 'recurrence' => $recurrence, 'sessions' => $sessions];
}
function _fn_generate_course_lessons($courseId, $sessId, $courseTitle, $sessData)
{
	$startDate = trim((string)($sessData['sess_startdate'] ?? ''));
	if ($startDate === '') return 0;

	$calc = _fn_calc_course_schedule(
		$startDate,
		$sessData['sess_starttime'] ?? '09:00',
		$sessData['sess_onweek'] ?? '',
		$sessData['sess_lesson'] ?? 1,
		$sessData['sess_duration'] ?? 60
	);

	$lessons = count($calc['sessions']);
	$batchNo = (int)($sessData['sess_batch'] ?? 1);
	$subName = !empty($sessData['sess_altname']) ? $sessData['sess_altname'] : "第{$batchNo}梯次";
	$locStr  = trim((string)($sessData['sess_location'] ?? '線上視訊會議室'));

	foreach ($calc['sessions'] as $item) {
		$lNo       = (int)$item['lesson_no'];
		$lessonTag = ($lessons > 1) ? " 第{$lNo}/{$lessons}堂" : '';
		$title     = "{$courseTitle} ({$subName}{$lessonTag})";

		DB->insert('fsl_course_lessons', [
			'course_id'     => (int)$courseId,
			'sess_id'       => (int)$sessId,
			'less_no'       => $lNo,
			'less_title'    => $title,
			'less_start_at' => $item['start_at'],
			'less_end_at'   => $item['end_at'],
			'less_location' => $locStr,
			'less_status'   => 1
		]);
		$lessId = (int)DB->lastInsertId();

		$schData = [
			'sch_source'         => 2,
			'course_id'          => (int)$courseId,
			'cses_id'            => $lessId,
			'sch_category'       => 'remind',
			'sch_title'          => "【課前提醒】{$title}",
			'sch_color'          => '#f59e0b',
			'sch_start_at'       => date('Y-m-d H:i:s', strtotime($item['start_at'] . ' -1 day')),
			'sch_end_at'         => $item['start_at'],
			'sch_all_day'        => 0,
			'sch_trigger_enable' => 1,
			'sch_trigger_at'     => date('Y-m-d H:i:s', strtotime($item['start_at'] . ' -1 day')),
			'sch_target_type'    => 2,
			'sch_target_ids'     => (string)$courseId,
			'sch_channels'       => 'noti,email',
			'arti_keycode'       => 'NOTI_COURSE_START',
			'sch_exec_status'    => 0
		];

		// 先檢查 fsl_schedules 是否已存在相同的 (sch_source=2, cses_id=$lessId)，避免撞到 uk_cses_sync
		$existSchId = (int)DB->single("SELECT sch_id FROM fsl_schedules WHERE sch_source = 2 AND cses_id = ?", [$lessId]);
		if ($existSchId > 0) {
			DB->update('fsl_schedules', $schData, ['sch_id' => $existSchId]);
		} else {
			DB->insert('fsl_schedules', $schData);
		}
	}
	return $lessons;
}

/**
 * 當梯次日期、時間、上課星期、堂數或開放狀態修改時，重算並同步更新尚未上課的單堂課次與課前提醒
 * （保留 less_status >= 2 已上完或延期紀錄，僅重整 less_status = 1 的未來課堂）
 *
 * @param int    $courseId    課程主鍵 ID
 * @param int    $sessId      開課梯次主鍵 ID
 * @param string $courseTitle 課程名稱
 * @param array  $sessData    最新梯次資料陣列
 * @return int                重新產生的課堂筆數
 */
function _fn_sync_course_lessons($courseId, $sessId, $courseTitle, $sessData)
{
	if ($courseId <= 0 || $sessId <= 0) return 0;

	// 1. 撈出該梯次所有「尚未上課 (less_status = 1)」的單堂課次 ID，連同其尚未執行的課前提醒排程一併清除
	$pendingLessons = DB->query(
		"SELECT less_id FROM fsl_course_lessons WHERE course_id = ? AND sess_id = ? AND less_status = 1",
		array((int)$courseId, (int)$sessId)
	);
	if (is_array($pendingLessons) && !empty($pendingLessons)) {
		$lessIds = array_column($pendingLessons, 'less_id');
		$inList  = implode(',', array_map('intval', $lessIds));
		DB->query("DELETE FROM fsl_schedules WHERE sch_source = 2 AND cses_id IN ({$inList}) AND sch_exec_status = 0");
		DB->query("DELETE FROM fsl_course_lessons WHERE less_id IN ({$inList})");
	}

	// 2. 若梯次狀態為停開或刪除 (0 或 9)，則不再重新產生課堂
	$sessStatus = (int)($sessData['sess_status'] ?? 1);
	if ($sessStatus === 0 || $sessStatus === 9) {
		return 0;
	}

	// 3. 依最新梯次參數重新展開寫入 fsl_course_lessons 與課前提醒排程
	return _fn_generate_course_lessons($courseId, $sessId, $courseTitle, $sessData);
}

/**
 * 依據課程梯次設定，自動展開各堂課起訖時間並批次寫入全站排程表 (fsl_schedules)
 * 同時為每堂課建立開課前 24 小時的課前提醒通知觸發排程 (sch_source = 2)
 *
 * @param int    $courseId    課程主鍵 ID (對應 fsl_courses.course_id)
 * @param int    $sessId      開課梯次主鍵 ID (對應 fsl_course_sessions.sess_id)
 * @param string $courseTitle 課程名稱 (用於組裝排程標題)
 * @param array  $sessData    梯次資料陣列，需包含 sess_startdate、sess_starttime、sess_onweek、sess_lesson、sess_duration、sess_batch、sess_altname
 * @return int                實際寫入 fsl_schedules 的堂數筆數
 */
function _fn_insert_session_schedules($courseId, $sessId, $courseTitle, $sessData)
{
	$startDate = trim((string)($sessData['sess_startdate'] ?? ''));
	if ($startDate === '') return 0;

	$calc = _fn_calc_course_schedule(
		$startDate,
		$sessData['sess_starttime'] ?? '09:00',
		$sessData['sess_onweek'] ?? '',
		$sessData['sess_lesson'] ?? 1,
		$sessData['sess_duration'] ?? 60
	);

	$lessons = count($calc['sessions']);
	$batchNo = (int)($sessData['sess_batch'] ?? 1);
	$subName = !empty($sessData['sess_altname']) ? $sessData['sess_altname'] : "第{$batchNo}梯次";

	foreach ($calc['sessions'] as $item) {
		$lessonTag = ($lessons > 1) ? " 第{$item['lesson_no']}/{$lessons}堂" : '';
		$trigAt    = date('Y-m-d H:i:s', strtotime($item['start_at'] . ' -1 day'));

		DB->insert('fsl_schedules', [
			'sch_source'         => 2,
			'course_id'          => (int)$courseId,
			'cses_id'            => (int)$sessId,
			'sch_category'       => 'course',
			'sch_title'          => "【課堂】{$courseTitle} ({$subName}{$lessonTag})",
			'sch_color'          => '#3b82f6',
			'sch_start_at'       => $item['start_at'],
			'sch_end_at'         => $item['end_at'],
			'sch_all_day'        => 0,
			'sch_trigger_enable' => 1,
			'sch_trigger_at'     => $trigAt,
			'sch_target_type'    => 2,
			'sch_target_ids'     => (string)$courseId,
			'sch_channels'       => 'noti,email',
			'arti_keycode'       => 'NOTI_COURSE_START',
			'sch_exec_status'    => 0
		]);
	}
	return $lessons;
}
/**
 * 當梯次日期、時間、上課星期或堂數修改時，重算並同步更新尚未執行的日曆排程
 * （保留 sch_exec_status = 1 已完課紀錄，僅重整 sch_exec_status = 0 的未來排程）
 *
 * @param int    $courseId    課程主鍵 ID
 * @param int    $sessId      開課梯次主鍵 ID
 * @param string $courseTitle 課程名稱
 * @param array  $sessData    最新梯次資料陣列
 * @return int                重新產生的排程堂數
 */
function _fn_sync_session_schedules($courseId, $sessId, $courseTitle, $sessData)
{
	if ($courseId <= 0 || $sessId <= 0) return 0;

	// 1. 清除該梯次所有「尚未執行/未上課 (sch_exec_status = 0)」的系統自動排程
	DB->query(
		"DELETE FROM fsl_schedules WHERE sch_source = 2 AND course_id = ? AND cses_id = ? AND sch_exec_status = 0",
		array((int)$courseId, (int)$sessId)
	);

	// 2. 若梯次狀態為停開或刪除 (0 或 9)，則不再重新產生排程
	$sessStatus = (int)($sessData['sess_status'] ?? 1);
	if ($sessStatus === 0 || $sessStatus === 9) {
		return 0;
	}

	// 3. 依最新開課日期、星期與總堂數重新展開寫入 fsl_schedules
	return _fn_insert_session_schedules($courseId, $sessId, $courseTitle, $sessData);
}


/**
 * 通用資格與優惠條件規則驗證引擎
 * @param object DB          PDO 資料庫物件
 * @param int    $mb_id       會員 ID
 * @param int    $target_type 1=課程方案, 2=禮品優惠, 3=限定素材
 * @param int    $target_id   目標主鍵 ID
 * @return array ['pass' => bool, 'message' => string]
 */
function _fn_checkEligibility($pdoDB, $mb_id, $target_type, $target_id)
{
	$rules = DB->query(
		"SELECT * FROM fsl_eligibility_rules WHERE erule_target_type = ? AND erule_target_id = ? AND erule_status = 1 ORDER BY erule_sort ASC, erule_id ASC",
		array((int)$target_type, (int)$target_id)
	);

	// 若無設定任何限制條件，直接放行
	if (empty($rules) || !is_array($rules)) {
		return array('pass' => true, 'message' => '');
	}

	// 預先撈取會員基本資料（含加密欄位解密）
	$member = ($mb_id > 0) ? DB->row("SELECT * FROM fsl_members WHERE mb_id = ?", array((int)$mb_id)) : null;
	if (!$member) {
		return array('pass' => false, 'message' => '請先登入會員帳號以驗證優惠資格！');
	}

	foreach ($rules as $r) {
		$type = trim((string)$r['erule_type']);
		$op   = strtoupper(trim((string)$r['erule_operator']));
		$val  = trim((string)$r['erule_val']);
		$msg  = trim((string)$r['erule_fail_msg']) ?: '您目前不符合此優惠方案的適用條件。';
		$ok   = false;

		switch ($type) {
			// 1. 報名/活動時間區間 (BETWEEN: 2026-11-01 00:00:00,2026-11-30 23:59:59)
			case 'time_range':
				$parts = array_map('trim', explode(',', $val));
				if (count($parts) === 2) {
					$nowTs = time();
					$ok = ($nowTs >= strtotime($parts[0]) && $nowTs <= strtotime($parts[1]));
				}
				break;

			// 2. 會員性別 (F / M / N)
			case 'gender':
				$mbGender = strtoupper(trim((string)($member['mb_gender'] ?? 'N')));
				$allowArr = array_map('trim', explode(',', strtoupper($val)));
				$ok = ($op === 'NOT_IN' || $op === '!=')
					? !in_array($mbGender, $allowArr, true)
					: in_array($mbGender, $allowArr, true);
				break;

			// 3. 當月壽星驗證 (比對 fsl_members.mb_birth 的月份)
			case 'birthday_month':
				if (!empty($member['mb_birth'])) {
					$birthMonth = (int)date('m', strtotime($member['mb_birth']));
					$nowMonth   = (int)date('m');
					$ok = ($birthMonth === $nowMonth);
				}
				break;

			// 4. 居住城市篩選 (例如：01,02 代表台北市、新北市)
			case 'city':
				$mbCity   = trim((string)($member['mb_city'] ?? ''));
				$cityList = array_map('trim', explode(',', $val));
				$ok = ($mbCity !== '') && (
					($op === 'NOT_IN' || $op === '!=')
					? !in_array($mbCity, $cityList, true)
					: in_array($mbCity, $cityList, true)
				);
				break;

			// 5. 會員等級門檻 (mb_level)
			case 'mb_level':
				$mbLvl = (int)($member['mb_level'] ?? 1);
				if ($op === '>=') $ok = ($mbLvl >= (int)$val);
				elseif ($op === '<=') $ok = ($mbLvl <= (int)$val);
				elseif ($op === 'IN') $ok = in_array((string)$mbLvl, array_map('trim', explode(',', $val)), true);
				else $ok = ($mbLvl === (int)$val);
				break;

			// 6. MySQL 累計消費金額門檻查詢 (fsl_orders)
			case 'total_spent':
				$spent = (float)DB->single(
					"SELECT COALESCE(SUM(ord_total), 0) FROM fsl_orders WHERE mb_id = ? AND ord_status IN (2, 3, 4)",
					array((int)$mb_id)
				);
				$ok = ($op === '<=') ? ($spent <= (float)$val) : ($spent >= (float)$val);
				break;

			// 7. 身分證字號尾數篩選 (例如：1,3,5,7,9 代表奇數尾號)
			case 'id_last_digit':
				if (!empty($member['mb_idno'])) {
					$deIdNo    = _fn_safe_dec_name($member['mb_idno']);
					$lastDigit = substr(trim($deIdNo), -1);
					$allowDigs = array_map('trim', explode(',', $val));
					$ok = in_array($lastDigit, $allowDigs, true);
				}
				break;

			// 8. 白名單自訂 PHP 擴充函式 (例如 erule_val = '_fn_custom_rule_vip_first_order')
			case 'php_callback':
				if (preg_match('/^_fn_custom_rule_[a-zA-Z0-9_]+$/', $val) && function_exists($val)) {
					$ok = (bool)$val($pdoDB, $member, $target_id);
				}
				break;
			// 9. 安全預設 SQL 條件檢查 (custom_sql_check)
			case 'custom_sql_check':
				$preset = strtoupper(trim($val));
				if ($preset === 'COURSE_ORDER_COMPLETED') {
					// 檢查會員是否至少有一筆「已完成 (ord_status=4)」且內含課程的訂單
					$cnt = (int)DB->single("
						SELECT COUNT(*)
						FROM fsl_orders o
						INNER JOIN fsl_order_items oi ON o.ord_id = oi.ord_id AND oi.ordi_type = 1
						WHERE o.mb_id = ? AND o.ord_status = 4
					", array((int)$mb_id));
					$ok = ($cnt > 0);
				} elseif ($preset === 'HAS_LINE_BOUND') {
					$ok = !empty($member['mb_linesub']);
				}
				break;
		}

		// 只要有任何一條規則未通過，立即中斷並回傳該條規則的專屬提示警語
		if (!$ok) {
			return array('pass' => false, 'message' => $msg);
		}
	}

	return array('pass' => true, 'message' => '');
}


function _fn_get_pointinfo($mb_id, $syncMember = false, $dbObj = null)
{
	$mb_id = (int)$mb_id;
	$emptyInfo = array(
		'available'    => 0,
		'total_earned' => 0,
		'total_spent'  => 0,
		'last_balance' => 0,
		'record_count' => 0
	);
	if ($mb_id <= 0) {
		return $emptyInfo;
	}

	// 同時相容後台 DB 常數與前台 $DB 變數
	/*
		$db = $dbObj ?: (defined('DB') ? DB : ($GLOBALS['DB'] ?? null));
		if (!$db) {
			return $emptyInfo;
		}
		*/
	// 1. 從 fsl_points 有效流水帳彙算總淨額、總入帳與總支出
	$row = DB->row(
		"SELECT
				COALESCE(SUM(pt_trade), 0) AS net_available,
				COALESCE(SUM(CASE WHEN pt_trade > 0 THEN pt_trade ELSE 0 END), 0) AS total_earned,
				COALESCE(SUM(CASE WHEN pt_trade < 0 THEN ABS(pt_trade) ELSE 0 END), 0) AS total_spent,
				COUNT(pt_id) AS record_count
			FROM fsl_points
			WHERE mb_id = ? AND pt_status = 1",
		array($mb_id)
	);

	// 2. 取得最新一筆有效的流水帳結餘欄位 (pt_available)
	$lastBal = (int)DB->single(
		"SELECT pt_available FROM fsl_points WHERE mb_id = ? AND pt_status = 1 ORDER BY pt_id DESC LIMIT 1",
		array($mb_id)
	);

	$available = max(0, (int)($row['net_available'] ?? 0));

	// 3. 若開啟校準，則將 fsl_members.mb_points 同步為流水帳彙算出的精準餘額
	if ($syncMember) {
		DB->query("UPDATE fsl_members SET mb_points = ? WHERE mb_id = ?", array($available, $mb_id));
	}

	return array(
		'available'    => $available,
		'total_earned' => (int)($row['total_earned'] ?? 0),
		'total_spent'  => (int)($row['total_spent'] ?? 0),
		'last_balance' => $lastBal,
		'record_count' => (int)($row['record_count'] ?? 0)
	);
}



/**
 * 自動應答機器人引擎：比對會員訊息並依權重隨機挑選不同口吻/語氣回覆寫入 fsl_messages
 *
 * @param int $triggerMsgId 會員剛發送的訊息 ID (fsl_messages.msg_id)
 * @return array ['matched' => bool, 'robot_id' => int, 'reply_msg_id' => int, 'tone' => string]
 */
function _fn_robot_auto_reply($triggerMsgId)
{
	$triggerMsgId = (int)$triggerMsgId;
	if ($triggerMsgId <= 0) {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	// 防護 1：檢查全站自動應答總開關（fsl_sysconfig 若設定為 '0' 則暫停自動應答）
	$sysRobotCfg = DB->getConfigVal('mess_robot');
	if (is_array($sysRobotCfg) && isset($sysRobotCfg['config_value']) && (string)$sysRobotCfg['config_value'] === '0') {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	// 查詢觸發的會員訊息（必須放在防護 2 之前）
	$msgRow = DB->row("SELECT * FROM fsl_messages WHERE msg_id = ? AND msg_status = 1", array($triggerMsgId));
	if (!$msgRow || (int)$msgRow['sender_type'] !== 1) {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	$threadId = ((int)$msgRow['parent_id'] > 0) ? (int)$msgRow['parent_id'] : $triggerMsgId;

	// 防護 2：若該對話串已經有「後台真人管理員 (sender_type=2)」回覆過，機器人自動退場不插嘴
	if ((int)$msgRow['parent_id'] > 0) {
		$hasHumanAdminReplied = (int)DB->single(
			"SELECT COUNT(*) FROM fsl_messages WHERE parent_id = ? AND sender_type = 2 AND msg_status = 1",
			array($threadId)
		);
		if ($hasHumanAdminReplied > 0) {
			return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
		}
	}

	$mbId    = (int)$msgRow['sender_id'];
	$msgCat  = (int)$msgRow['msg_category'];
	$rawText = mb_strtolower(trim($msgRow['msg_title'] . ' ' . strip_tags((string)$msgRow['msg_content'])), 'UTF-8');

	if ($rawText === '') {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	// 撈取啟用中的自動應答規則（限定全分類通用 0 或符合當前訊息分類）
	$rules = DB->query("
    SELECT *
    FROM fsl_robot
    WHERE rob_status = 1 AND (rob_category = 0 OR rob_category = ?)
    ORDER BY rob_priority ASC, rob_id ASC
  ", array($msgCat));

	if (!is_array($rules) || empty($rules)) {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	$bestRule  = null;
	$bestScore = 0;

	foreach ($rules as $rule) {
		$kwStr = trim((string)($rule['rob_keywords'] ?? ''));
		if ($kwStr === '') continue;

		$kwList = array_filter(array_map('trim', preg_split('/[,，、\n]+/u', mb_strtolower($kwStr, 'UTF-8'))));
		if (empty($kwList)) continue;

		$matchMode = (int)($rule['rob_match_mode'] ?? 1);
		$hitCount  = 0;
		foreach ($kwList as $kw) {
			if ($kw !== '' && mb_strpos($rawText, $kw, 0, 'UTF-8') !== false) {
				$hitCount++;
			}
		}

		$score = 0;
		if ($matchMode === 1) {
			if ($hitCount > 0) {
				$score = ($hitCount * 20) + max(1, (200 - (int)$rule['rob_priority']) / 10);
			}
		} elseif ($matchMode === 2) {
			if ($hitCount === count($kwList)) {
				$score = ($hitCount * 35) + max(1, (200 - (int)$rule['rob_priority']) / 10);
			}
		} elseif ($matchMode === 3) {
			$topicLow = mb_strtolower(trim((string)$rule['rob_topic']), 'UTF-8');
			similar_text($rawText, $topicLow, $simPct);
			if ($hitCount > 0 || $simPct >= 45) {
				$score = ($hitCount * 15) + $simPct + max(1, (200 - (int)$rule['rob_priority']) / 10);
			}
		}

		if ($score > $bestScore) {
			$bestScore = $score;
			$bestRule  = $rule;
		}
	}

	if (!$bestRule) {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	$replies = json_decode((string)$bestRule['rob_replies'], true);
	if (!is_array($replies) || empty($replies)) {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	// 依權重進行隨機抽樣 (Weighted Random)
	$totalWeight = 0;
	foreach ($replies as $rep) {
		$totalWeight += max(1, (int)($rep['weight'] ?? 10));
	}
	$randPoint = mt_rand(1, $totalWeight);
	$cursor    = 0;
	$chosen    = $replies;

	foreach ($replies as $rep) {
		$cursor += max(1, (int)($rep['weight'] ?? 10));
		if ($randPoint <= $cursor) {
			$chosen = $rep;
			break;
		}
	}

	$replyText = trim((string)($chosen['content'] ?? ''));
	$toneTag   = trim((string)($chosen['tone'] ?? '標準應答'));
	if ($replyText === '') {
		return array('matched' => false, 'robot_id' => 0, 'reply_msg_id' => 0, 'tone' => '');
	}

	// 替換個人化動態變數（{會員姓名}、{日期}、{語氣標籤}、{會員等級}、{可用點數}、{最近訂單編號}）
	$mbName   = '學員';
	$mbLvlTxt = '一般會員';
	$availPts = '0';
	$lastOrd  = '無近期訂單';

	if ($mbId > 0) {
		$mbRow = DB->row("SELECT mb_name, mb_level FROM fsl_members WHERE mb_id = ?", array($mbId));
		if ($mbRow) {
			if (!empty($mbRow['mb_name'])) {
				$dec = _fn_safe_dec_name($mbRow['mb_name']);
				if (!empty($dec)) $mbName = $dec;
			}
			$lvlMap   = array(1 => '一般會員', 2 => '進階學員', 3 => '黃金高階 VIP', 4 => '黑鑽尊享 VIP');
			$mbLvlTxt = $lvlMap[(int)($mbRow['mb_level'] ?? 1)] ?? '一般會員';
		}
		if (function_exists('_fn_get_pointinfo')) {
			$ptInfo   = _fn_get_pointinfo($mbId);
			$availPts = number_format((int)($ptInfo['available'] ?? 0));
		}
		$ordNo = DB->single("SELECT ord_no FROM fsl_orders WHERE mb_id = ? ORDER BY ord_id DESC LIMIT 1", array($mbId));
		if (!empty($ordNo)) $lastOrd = $ordNo;
	}

	$replyText = str_replace(
		array('{會員姓名}', '{日期}', '{語氣標籤}', '{會員等級}', '{可用點數}', '{最近訂單編號}'),
		array($mbName, date('Y-m-d'), $toneTag, $mbLvlTxt, $availPts, $lastOrd),
		$replyText
	);

	$nowStr = date('Y-m-d H:i:s');
	$robId  = (int)$bestRule['rob_id'];

	DB->insert('fsl_messages', array(
		'parent_id'         => $threadId,
		'msg_created'       => $nowStr,
		'msg_category'      => $msgCat,
		'sender_type'       => 3, // 3 = 自動應答機器人
		'sender_id'         => $robId,
		'target_mode'       => 2,
		'target_mb_ids'     => json_encode(array($mbId)),
		'msg_title'         => 'Re: ' . $msgRow['msg_title'],
		'msg_content'       => $replyText,
		'msg_attachment'    => 'robot_tone:' . $toneTag,
		'msg_reply_status'  => 2,
		'msg_last_reply_at' => $nowStr,
		'msg_status'        => 1
	));
	$replyMsgId = (int)DB->lastInsertId();

	// 更新主對話串狀態（若規則設定 need_human=1 則維持 0-待後台回覆，否則標記 2-機器人已自動回覆）
	$newThreadStatus = ((int)($bestRule['rob_need_human'] ?? 0) === 1) ? 0 : 2;
	DB->update('fsl_messages', array(
		'msg_reply_status'  => $newThreadStatus,
		'msg_last_reply_at' => $nowStr
	), array('msg_id' => $threadId));

	// 累加規則命中次數
	DB->query("UPDATE fsl_robot SET rob_hit_count = rob_hit_count + 1 WHERE rob_id = ?", array($robId));

	return array(
		'matched'      => true,
		'robot_id'     => $robId,
		'reply_msg_id' => $replyMsgId,
		'tone'         => $toneTag
	);
}

/**
 * 為已報名學員向 Zoom 專業版註冊會議參加者，取得個人專屬加密加入連結並推播通知
 */
function _fn_enroll_register_zoom(int $enrId, bool $sendNoti = true): array
{
	require_once(__DIR__ . '/zoom_api.inc.php');

	$row = DB->row("
    SELECT e.*, s.sess_batch, s.sess_startdate, s.sess_starttime,
           s.sess_meetingid, s.sess_passcode, s.sess_join_url, s.sess_approval,
           c.course_title,
           m.mb_name, m.mb_email
    FROM fsl_course_enrolls e
    INNER JOIN fsl_course_sessions s ON e.sess_id = s.sess_id
    LEFT JOIN fsl_courses c ON e.course_id = c.course_id
    LEFT JOIN fsl_members m ON e.mb_id = m.mb_id
    WHERE e.enr_id = ?
  ", [$enrId]);

	if (!$row) {
		return ['ok' => false, 'zoom_url' => '', 'msg' => '找不到指定的報名紀錄！'];
	}

	$meetId   = preg_replace('/\s+/', '', (string)($row['sess_meetingid'] ?? ''));
	$baseJoin = trim((string)($row['sess_join_url'] ?? ''));
	if ($meetId === '' && $baseJoin === '') {
		return ['ok' => false, 'zoom_url' => '', 'msg' => '此梯次尚未建立 Zoom 會議室！'];
	}

	$decName  = _fn_safe_dec_name($row['mb_name'] ?? '') ?: ('學員 #' . $row['mb_id']);
	$decEmail = _fn_safe_dec_name($row['mb_email'] ?? '');
	$finalUrl = '';

	if ($meetId !== '' && $decEmail !== '' && function_exists('_fn_zoom_add_registrant')) {
		$regRes = _fn_zoom_add_registrant($meetId, $decEmail, $decName, 'FSL學員');
		if ($regRes['ok'] && !empty($regRes['join_url'])) {
			$finalUrl = $regRes['join_url'];
		}
	}

	if ($finalUrl === '' && $baseJoin !== '') {
		$sep     = (strpos($baseJoin, '?') !== false) ? '&' : '?';
		$authSig = substr(hash_hmac('sha256', $row['sess_id'] . '_' . $enrId . '_' . $row['mb_id'], 'FSL_ZOOM_AUTH'), 0, 16);
		$finalUrl = $baseJoin . $sep . "fsl_enr={$enrId}&auth={$authSig}";
	}

	$nowStr  = date('Y-m-d H:i:s');
	$sentCnt = (int)($row['enr_link_sent_cnt'] ?? 0) + 1;

	DB->update('fsl_course_enrolls', [
		'enr_zoom_url'      => $finalUrl,
		'enr_link_sent_at'  => $nowStr,
		'enr_link_sent_cnt' => $sentCnt
	], ['enr_id' => $enrId]);

	if ($sendNoti) {
		$cTitle    = $row['course_title'] ?? '課程直播';
		$batchNo   = (int)$row['sess_batch'];
		$meetPwd   = $row['sess_passcode'] ?? '';
		$startTime = ($row['sess_startdate'] ?? '') . ' ' . substr((string)($row['sess_starttime'] ?? ''), 0, 5);

		$notiTitle = "【上課通知】《{$cTitle}》第 {$batchNo} 梯 Zoom 專屬教室連結";
		$notiBody  = "親愛的 {$decName} 您好，您報名的《{$cTitle}》（第 {$batchNo} 梯，開課時間：{$startTime}）已完成 Zoom 會議室註冊。\n"
			. "會議室 ID：{$meetId}｜密碼：{$meetPwd}\n"
			. "您的個人專屬進入連結（請勿轉傳）：{$finalUrl}";

		try {
			DB->insert('fsl_notifications', [
				'mb_id'       => (int)$row['mb_id'],
				'no_category' => 2,
				'no_title'    => $notiTitle,
				'no_content'  => $notiBody
			]);
			//派發 Zoom 專屬教室連結時同步 LINE 推播
			if (function_exists('_fn_send_line_push')) {
				//_fn_send_line_push((int)$row['mb_id'], $notiTitle . "\n\n" . $notiBody);
			}
		} catch (Throwable $e) {
		}
	}

	return ['ok' => true, 'zoom_url' => $finalUrl, 'sent_cnt' => $sentCnt, 'sent_at' => $nowStr, 'msg' => '已完成 Zoom 會議註冊並派發專屬連結'];
}
//************************************ ****************************************//
//********************************** 通知與推播 *********************************//
//************************************ ****************************************//
/**
 * 透過 LINE Messaging API Push 發送一對一即時通知給已綁定 LINE 的會員
 * @param int|string $mbIdOrSub 傳入會員整數 mb_id 或直接傳入 U 開頭的 mb_linesub
 * @param string     $text      要發送的純文字訊息內容
 * @return array ['ok' => bool, 'msg' => string]
 */
function _fn_send_line_push($mbIdOrSub, string $text): array
{
	require_once(__DIR__ . '/oauth_config.inc.php');

	if (!defined('LINE_MSG_ACCESS_TOKEN') || LINE_MSG_ACCESS_TOKEN === '') {
		return ['ok' => false, 'msg' => '尚未設定 LINE_MSG_ACCESS_TOKEN'];
	}

	$lineSub = '';
	if (is_int($mbIdOrSub) || ctype_digit((string)$mbIdOrSub)) {
		$mbId = (int)$mbIdOrSub;
		if ($mbId > 0) {
			$lineSub = trim((string)DB->single("SELECT mb_linesub FROM fsl_members WHERE mb_id = ?", [$mbId]));
		}
	} else {
		$lineSub = trim((string)$mbIdOrSub);
	}

	if ($lineSub === '') {
		return ['ok' => false, 'msg' => '該會員尚未綁定 LINE 帳號，略過 LINE 推播'];
	}

	$pushUrl = 'https://' . 'api.line.me' . '/v2/bot/message/push';
	$payload = json_encode([
		'to'       => $lineSub,
		'messages' => [
			[
				'type' => 'text',
				'text' => $text
			]
		]
	], JSON_UNESCAPED_UNICODE);

	$ch = curl_init($pushUrl);
	curl_setopt_array($ch, [
		CURLOPT_POST           => true,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 12,
		CURLOPT_HTTPHEADER     => [
			'Content-Type: application/json',
			'Authorization: Bearer ' . LINE_MSG_ACCESS_TOKEN
		],
		CURLOPT_POSTFIELDS     => $payload
	]);
	$resp     = curl_exec($ch);
	$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	if ($httpCode === 200) {
		return ['ok' => true, 'msg' => 'LINE 推播發送成功'];
	}

	$errData = json_decode((string)$resp, true) ?: [];
	$errMsg  = $errData['message'] ?? "HTTP {$httpCode}";
	return ['ok' => false, 'msg' => "LINE 推播失敗（可能尚未加入官方帳號好友）：{$errMsg}"];
}
/**
 * 全站會員通知統一發送中樞：
 * 1. 寫入站內通知 (fsl_notifications)
 * 2. 檢查全站總開關 mail_noti_enable，開啟時自動寄送完全相同內容之電子郵件
 * 3. 僅當明確傳入 $lineText 時（例如 Zoom 教室連結註冊成功）才發送一則 LINE 推播
 */
function _fn_send_member_notice(int $mbId, int $category, string $title, string $content, string $lineText = ''): array
{
	if ($mbId <= 0 || $title === '') {
		return ['noti' => false, 'email' => false, 'line' => false];
	}
	require_once __DIR__ . '/email.inc.php';

	$notiOk  = false;
	$emailOk = false;
	$lineOk  = false;

	// 1. 寫入站內通知
	try {
		DB->insert('fsl_notifications', [
			'mb_id'       => $mbId,
			'no_category' => $category,
			'no_title'    => $title,
			'no_content'  => $content
		]);
		$notiOk = true;
	} catch (Throwable $e) {
		error_log('[_fn_send_member_notice] 站內信寫入失敗：' . $e->getMessage());
	}

	// 2. 檢查後台「全站站內信同步寄送電子郵件」總開關 (mail_noti_enable)
	$mailEnabled = function_exists('get_config_value')
		? ((string)get_config_value('mail_noti_enable', 'value', '1') === '1')
		: true;

	if ($mailEnabled) {
		$mbRow = DB->row("SELECT mb_name, mb_title, mb_email FROM fsl_members WHERE mb_id = ?", [$mbId]);
		if ($mbRow && !empty($mbRow['mb_email'])) {
			$toEmail = _fn_safe_dec_name($mbRow['mb_email']);
			$toName  = _fn_safe_dec_name($mbRow['mb_name']) ?: ($mbRow['mb_title'] ?? '貴賓會員');
			if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) && function_exists('_fn_email_sending')) {
				$htmlBody = '<div style="font-family: sans-serif; line-height: 1.8; color: #212529;">'
					. nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8'))
					. '<hr style="border:0; border-top:1px solid #dee2e6; margin:20px 0;">'
					. '<p style="font-size:12px; color:#6c757d;">本信件由 Fifth Season Life 人生第五季系統自動發送。</p>'
					. '</div>';
				$emailOk = (bool)_fn_email_sending($title, $htmlBody, [[$toEmail, $toName]]);
			}
		}
	}

	// 3. 僅當明確傳入 $lineText（課程 Zoom 註冊完成專屬推播）時才呼叫 LINE Push
	if ($lineText !== '' && function_exists('_fn_send_line_push')) {
		$lRes   = _fn_send_line_push($mbId, $lineText);
		$lineOk = !empty($lRes['ok']);
	}

	return ['noti' => $notiOk, 'email' => $emailOk, 'line' => $lineOk];
}
//======================================================================//
//======================== 優惠贈品相關活動 ===============================//
//======================================================================//
/**
 * 通用數據驅動抽獎／刮刮樂自動派發引擎
 * 自動掃描所有進行中的 fsl_lotteries，逐一驗證 lot_min_lvl、次數上限週期與 fsl_eligibility_rules (target_type=5)
 */
function _fn_dispatch_eligible_lotteries(int $mbId, string $uniqueEventTag = ''): array
{
	if ($mbId <= 0) return [];

	$member = DB->row("SELECT mb_id, mb_level FROM fsl_members WHERE mb_id = ? AND mb_status IN (1, 2)", [$mbId]);
	if (!$member) return [];
	$mbLvl = (int)($member['mb_level'] ?? 1);

	// 1. 撈取所有進行中且符合等級與時間區間的活動（不寫死任何 lot_keycode 或 lot_mode）
	$lotteries = DB->query("
		SELECT * FROM fsl_lotteries
		WHERE lot_status = 1
		  AND lot_min_lvl <= ?
		  AND (lot_start_at IS NULL OR lot_start_at <= NOW())
		  AND (lot_end_at IS NULL OR lot_end_at >= NOW())
		ORDER BY lot_id ASC
	", [$mbLvl]) ?: [];

	// lot_mode 對應 fsl_gift_records.grec_source_type：1=優惠卡片, 2=幸運輪盤, 3->6(刮刮樂), 4->7(驚喜寶箱)
	$modeToSourceType = [1 => 1, 2 => 2, 3 => 6, 4 => 7];
	$dispatched = [];

	foreach ($lotteries as $lot) {
		$lotId      = (int)$lot['lot_id'];
		$lotMode    = (int)$lot['lot_mode'];
		$srcType    = $modeToSourceType[$lotMode] ?? 6;
		$limitUser  = (int)($lot['lot_limit_per_user'] ?? 0);
		$limitPer   = (int)($lot['lot_limit_period'] ?? 0); // 0=活動總計, 1=每日, 2=每週, 3=每月

		// 2. 防止同一觸發事件（如同一筆訂單完成）重複派發
		if ($uniqueEventTag !== '') {
			$dup = (int)DB->single(
				"SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND grec_source_id = ? AND grec_shipping_note = ?",
				[$mbId, $lotId, $uniqueEventTag]
			);
			if ($dup > 0) continue;
		}

		// 3. 檢查資料表設定的參加次數上限與重置週期
		if ($limitUser > 0) {
			$periodSql = '';
			if ($limitPer === 1) $periodSql = " AND DATE(grec_created) = CURDATE()";
			elseif ($limitPer === 2) $periodSql = " AND YEARWEEK(grec_created, 1) = YEARWEEK(NOW(), 1)";
			elseif ($limitPer === 3) $periodSql = " AND DATE_FORMAT(grec_created, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')";

			$usedCnt = (int)DB->single(
				"SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND grec_source_id = ? AND grec_status != 9{$periodSql}",
				[$mbId, $lotId]
			);
			if ($usedCnt >= $limitUser) continue;
		}

		// 4. 動態比對 fsl_eligibility_rules (erule_target_type = 5) 所有啟用條件
		if (function_exists('_fn_checkEligibility')) {
			$eli = _fn_checkEligibility(DB, $mbId, 5, $lotId);
			if (empty($eli['pass'])) continue;
		}

		// 5. 從 fsl_lottery_items 依權重與剩餘名額抽出獎項並寫入 fsl_gift_records
		$items = DB->query("
			SELECT li.*, g.gift_valid_days
			FROM fsl_lottery_items li
			INNER JOIN fsl_gifts g ON li.gift_id = g.gift_id AND g.gift_status = 1
			WHERE li.lot_id = ? AND (li.loti_quota = -1 OR li.loti_quota > li.loti_won_count)
			ORDER BY li.loti_slot_order ASC
		", [$lotId]) ?: [];

		if (empty($items)) continue;

		$totW   = array_sum(array_map(fn($it) => max(1, (int)$it['loti_weight']), $items));
		$rnd    = mt_rand(1, $totW);
		$acc    = 0;
		$picked = $items;
		foreach ($items as $it) {
			$acc += max(1, (int)$it['loti_weight']);
			if ($rnd <= $acc) {
				$picked = $it;
				break;
			}
		}

		$vDays = (int)($picked['gift_valid_days'] ?? 30);
		$expAt = ($vDays > 0) ? date('Y-m-d H:i:s', strtotime("+{$vDays} days")) : null;

		DB->insert('fsl_gift_records', [
			'gift_id'            => (int)$picked['gift_id'],
			'mb_id'              => $mbId,
			'grec_source_type'   => $srcType,
			'grec_source_id'     => $lotId,
			'grec_status'        => 0,
			'grec_expired_at'    => $expAt,
			'grec_shipping_note' => ($uniqueEventTag !== '' ? $uniqueEventTag : null)
		]);
		DB->query("UPDATE fsl_lottery_items SET loti_won_count = loti_won_count + 1 WHERE loti_id = ?", [(int)$picked['loti_id']]);
		DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [(int)$picked['gift_id']]);

		$dispatched[] = $lot;
	}

	return $dispatched;
}
/**
 * 【立即開獎觸發函式】依指定 lot_keycode 驗證項目C資格並產生開獎前端資料包
 * 可放於登入成功、結帳完成等任何即時互動位置
 */
function _fn_lottery_trigger_now(string $keycode, int $mbId = 0): ?array
{
	$keycode = trim($keycode);
	if ($mbId <= 0) {
		$mbId = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);
	}
	if ($keycode === '' || $mbId <= 0) return null;

	$member = DB->row("SELECT * FROM fsl_members WHERE mb_id = ? AND mb_status IN (1, 2)", [$mbId]);
	if (!$member) return null;
	$mbLvl = (int)($member['mb_level'] ?? 1);

	// 1. 找出有效的項目A（必須至少有 1 筆項目B，且至少有 1 筆啟用中的項目C規則）
	$lot = DB->row("
		SELECT l.*
		FROM fsl_lotteries l
		WHERE l.lot_keycode = ?
		  AND l.lot_status = 1
		  AND l.lot_min_lvl <= ?
		  AND (l.lot_start_at IS NULL OR l.lot_start_at <= NOW())
		  AND (l.lot_end_at IS NULL OR l.lot_end_at >= NOW())
		  AND EXISTS (SELECT 1 FROM fsl_lottery_items li WHERE li.lot_id = l.lot_id)
		  AND EXISTS (SELECT 1 FROM fsl_eligibility_rules er WHERE er.erule_target_type = 5 AND er.erule_target_id = l.lot_id AND er.erule_status = 1)
		LIMIT 1
	", [$keycode, $mbLvl]);

	if (!$lot) return null;
	$lotId = (int)$lot['lot_id'];

	// 2. 檢查項目D重複紀錄次數是否超過 lot_limit_per_user（含週期重置）
	if (!_fn_lottery_check_quota_ok($lot, $mbId)) {
		return null;
	}

	// 3. 組合項目C（AND / OR 邏輯）驗證當前會員資格
	if (!_fn_lottery_eval_rules($lotId, $member)) {
		return null;
	}

	// 4. 撈取有效項目B（lot_mode 2/3 權重擇一；1/4 全數綑綁）
	$items = DB->query("
		SELECT li.*, g.gift_title, g.gift_subtitle, g.gift_type, g.gift_pts, g.gift_discount_usd, g.gift_cover
		FROM fsl_lottery_items li
		LEFT JOIN fsl_gifts g ON li.gift_id = g.gift_id
		WHERE li.lot_id = ? AND (li.loti_quota = -1 OR li.loti_quota > li.loti_won_count)
		ORDER BY li.loti_slot_order ASC
	", [$lotId]) ?: [];

	if (empty($items)) return null;

	$mode = (int)$lot['lot_mode'];
	if (in_array($mode, [2, 3], true)) {
		// 輪盤與刮刮樂：依權重擇一（並回傳完整格位供輪盤繪製）
		$picked = _fn_lottery_weighted_pick($items);
		return [
			'lot_id'      => $lotId,
			'lot_mode'    => $mode,
			'lot_title'   => $lot['lot_title'],
			'lot_subtitle'=> $lot['lot_subtitle'] ?? '',
			'is_bundle'   => false,
			'won_items'   => [$picked],
			'all_slots'   => $items
		];
	}

	// 優惠卡片 / 驚喜寶箱：全數綑綁
	return [
		'lot_id'      => $lotId,
		'lot_mode'    => $mode,
		'lot_title'   => $lot['lot_title'],
		'lot_subtitle'=> $lot['lot_subtitle'] ?? '',
		'is_bundle'   => true,
		'won_items'   => $items,
		'all_slots'   => $items
	];
}
/**
 * 【準備開獎寫入項目D函式】
 * - 系統派發：_fn_lottery_prepare_draw() -> 全面掃描有設定項目C的有效項目A，寫入符合資格會員之項目D (grec_status=4)
 * - 手動派發：_fn_lottery_prepare_draw($lotId, [mbId1, mbId2]) -> 管理者指定會員直接派發 (grec_status=4)
 */
function _fn_lottery_prepare_draw(?int $specificLotId = null, array $manualMbIds = []): int
{
	$isManual = !empty($manualMbIds);

	if ($specificLotId !== null && $specificLotId > 0) {
		$sql = "SELECT * FROM fsl_lotteries WHERE lot_id = ? AND lot_status = 1";
		if (!$isManual) {
			$sql .= " AND EXISTS (SELECT 1 FROM fsl_eligibility_rules er WHERE er.erule_target_type = 5 AND er.erule_target_id = fsl_lotteries.lot_id AND er.erule_status = 1)";
		}
		$lotteries = DB->query($sql, [$specificLotId]) ?: [];
	} else {
		// 系統派發全面掃描：沒有建立項目C的項目A不會被系統自動處理
		$lotteries = DB->query("
			SELECT l.*
			FROM fsl_lotteries l
			WHERE l.lot_status = 1
			  AND (l.lot_start_at IS NULL OR l.lot_start_at <= NOW())
			  AND (l.lot_end_at IS NULL OR l.lot_end_at >= NOW())
			  AND EXISTS (SELECT 1 FROM fsl_lottery_items li WHERE li.lot_id = l.lot_id)
			  AND EXISTS (SELECT 1 FROM fsl_eligibility_rules er WHERE er.erule_target_type = 5 AND er.erule_target_id = l.lot_id AND er.erule_status = 1)
			ORDER BY l.lot_id ASC
		") ?: [];
	}

	$modeToSource = [1 => 1, 2 => 2, 3 => 6, 4 => 7];
	$createdTotal = 0;

	foreach ($lotteries as $lot) {
		$lotId   = (int)$lot['lot_id'];
		$lotMode = (int)$lot['lot_mode'];
		$srcType = $modeToSource[$lotMode] ?? 1;

		$items = DB->query("SELECT * FROM fsl_lottery_items WHERE lot_id = ? ORDER BY loti_slot_order ASC", [$lotId]) ?: [];
		if (empty($items)) continue;

		// 決定候選會員清單
		if ($isManual) {
			$inIds   = implode(',', array_map('intval', $manualMbIds));
			$members = ($inIds !== '') ? (DB->query("SELECT * FROM fsl_members WHERE mb_id IN ({$inIds}) AND mb_status IN (1, 2)") ?: []) : [];
		} else {
			$members = DB->query("SELECT * FROM fsl_members WHERE mb_status IN (1, 2) AND mb_level >= ?", [(int)$lot['lot_min_lvl']]) ?: [];
		}

		foreach ($members as $mb) {
			$mbId = (int)$mb['mb_id'];
			if (!_fn_lottery_check_quota_ok($lot, $mbId)) continue;
			if (!$isManual && !_fn_lottery_eval_rules($lotId, $mb)) continue;

			if (in_array($lotMode, [2, 3], true)) {
				// 輪盤 / 刮刮樂：尚未開獎前 gift_id 為 NULL，grec_status = 4 (等待開獎)
				DB->insert('fsl_gift_records', [
					'gift_id'          => null,
					'mb_id'            => $mbId,
					'grec_source_type' => $srcType,
					'grec_source_id'   => $lotId,
					'grec_status'      => 4
				]);
				$createdTotal++;
			} else {
				// 優惠卡片 / 驚喜寶箱：依綁定項目B寫入 gift_id，grec_status = 4 (等待翻開領取)
				foreach ($items as $it) {
					$gId   = !empty($it['gift_id']) ? (int)$it['gift_id'] : null;
					$vDays = $gId ? (int)DB->single("SELECT gift_valid_days FROM fsl_gifts WHERE gift_id = ?", [$gId]) : 30;
					$expAt = ($vDays > 0) ? date('Y-m-d H:i:s', strtotime("+{$vDays} days")) : null;

					DB->insert('fsl_gift_records', [
						'gift_id'          => $gId,
						'mb_id'            => $mbId,
						'grec_source_type' => $srcType,
						'grec_source_id'   => $lotId,
						'grec_status'      => 4,
						'grec_expired_at'  => $expAt
					]);
					$createdTotal++;
				}
			}
		}
	}

	return $createdTotal;
}
function _fn_lottery_check_quota_ok(array $lot, int $mbId): bool
{
	$limitUser = (int)($lot['lot_limit_per_user'] ?? 0);
	if ($limitUser <= 0) return true;

	$limitPer  = (int)($lot['lot_limit_period'] ?? 0);
	$periodSql = '';
	if ($limitPer === 1) $periodSql = " AND DATE(grec_created) = CURDATE()";
	elseif ($limitPer === 2) $periodSql = " AND YEARWEEK(grec_created, 1) = YEARWEEK(NOW(), 1)";
	elseif ($limitPer === 3) $periodSql = " AND DATE_FORMAT(grec_created, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')";

	// 計算有效紀錄（包含已領取、等待開獎、以及已放棄 8，排除已過期作廢 9）
	$cnt = (int)DB->single(
		"SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND grec_source_id = ? AND grec_status != 9{$periodSql}",
		[$mbId, (int)$lot['lot_id']]
	);
	return ($cnt < $limitUser);
}
function _fn_lottery_eval_rules(int $lotId, array $member): bool
{
	$rules = DB->query(
		"SELECT * FROM fsl_eligibility_rules WHERE erule_target_type = 5 AND erule_target_id = ? AND erule_status = 1 ORDER BY erule_sort ASC, erule_id ASC",
		[$lotId]
	) ?: [];
	if (empty($rules)) return false;

	$mbId   = (int)$member['mb_id'];
	$result = null;

	foreach ($rules as $idx => $r) {
		$logic = strtoupper(trim((string)($r['erule_logical'] ?? 'AND')));
		$type  = trim((string)$r['erule_type']);
		$op    = strtoupper(trim((string)$r['erule_operator']));
		$val   = trim((string)$r['erule_val']);
		$pass  = false;

		if ($type === 'mb_id') {
			$list = array_map('intval', explode(',', $val));
			if ($op === 'IN') $pass = in_array($mbId, $list, true);
			elseif ($op === 'NOT_IN' || $op === '!=') $pass = !in_array($mbId, $list, true);
			else $pass = ($mbId === (int)$val);
		} elseif ($type === 'mb_level') {
			$lvl = (int)($member['mb_level'] ?? 1);
			if ($op === '>=') $pass = ($lvl >= (int)$val);
			elseif ($op === '<=') $pass = ($lvl <= (int)$val);
			elseif ($op === 'IN') $pass = in_array((string)$lvl, array_map('trim', explode(',', $val)), true);
			else $pass = ($lvl === (int)$val);
		} elseif ($type === 'total_spent') {
			$spent = (float)DB->single("SELECT COALESCE(SUM(ord_total), 0) FROM fsl_orders WHERE mb_id = ? AND ord_status IN (2,3,4)", [$mbId]);
			$pass  = ($op === '<=') ? ($spent <= (float)$val) : ($spent >= (float)$val);
		} elseif ($type === 'birthday_month') {
			$pass = !empty($member['mb_birth']) && ((int)date('m', strtotime($member['mb_birth'])) === (int)date('m'));
		} elseif ($type === 'gender') {
			$pass = (strtoupper((string)($member['mb_gender'] ?? '')) === strtoupper($val));
		} elseif ($type === 'city') {
			$pass = in_array(trim((string)($member['mb_city'] ?? '')), array_map('trim', explode(',', $val)), true);
		} elseif ($type === 'time_range') {
			$pts = array_map('trim', explode(',', $val));
			$now = time();
			$pass = (count($pts) === 2 && $now >= strtotime($pts[0]) && $now <= strtotime($pts[1]));
		} elseif ($type === 'custom_sql_check') {
			$preset = strtoupper($val);
			if ($preset === 'COURSE_ORDER_COMPLETED') {
				$c = (int)DB->single("SELECT COUNT(*) FROM fsl_orders o INNER JOIN fsl_order_items oi ON o.ord_id = oi.ord_id AND oi.ordi_type = 1 WHERE o.mb_id = ? AND o.ord_status = 4", [$mbId]);
				$pass = ($c > 0);
			} elseif ($preset === 'HAS_LINE_BOUND') {
				$pass = !empty($member['mb_linesub']);
			}
		}

		if ($idx === 0) {
			$result = $pass;
		} else {
			$result = ($logic === 'OR') ? ($result || $pass) : ($result && $pass);
		}
	}

	return (bool)$result;
}
function _fn_lottery_weighted_pick(array $items): array
{
	$totW = array_sum(array_map(fn($it) => max(1, (int)($it['loti_weight'] ?? 10)), $items));
	$rnd  = mt_rand(1, max(1, $totW));
	$acc  = 0;
	foreach ($items as $it) {
		$acc += max(1, (int)($it['loti_weight'] ?? 10));
		if ($rnd <= $acc) return $it;
	}
	return $items;
}

/**
 * 【取得獎項統一執行器】
 * - 虛擬獎品（點數/折價券/數位商品）：立即加點或解鎖，grec_status 設為 1（已領取）
 * - 實體獎品（含實體商品）：自動建立 $0 出貨訂單進入物流流程，grec_status 設為 0（待領取，待物流簽收後轉 1）
 */
function _fn_lottery_fulfill_gift(int $mbId, int $giftId, int $grecId = 0): array
{
	$gift = DB->row("SELECT * FROM fsl_gifts WHERE gift_id = ?", [$giftId]);
	if (!$gift) return ['ok' => false, 'msg' => '找不到對應獎項資料'];

	$nowStr     = date('Y-m-d H:i:s');
	$pts        = (int)($gift['gift_pts'] ?? 0);
	$merchIds   = array_filter(array_map('intval', explode(',', (string)($gift['gift_merch_ids'] ?? ''))));
	$hasPhysical = false;
	$physItems   = [];

	if (!empty($merchIds)) {
		$inM   = implode(',', $merchIds);
		$mRows = DB->query("SELECT * FROM fsl_merchandise WHERE merch_id IN ({$inM})") ?: [];
		foreach ($mRows as $mr) {
			if ((int)($mr['merch_type'] ?? 1) === 1) {
				$hasPhysical = true;
				$physItems[] = $mr;
			}
		}
	}

	// 1. 虛擬點數入帳（直接在現有 mb_points 累加，絕不覆蓋會員原有初始點數）
	if ($pts > 0) {
		DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$pts, $mbId]);
		$newBal = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mbId]);

		DB->query(
			"INSERT INTO fsl_points (pt_date, mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
			 VALUES (?, ?, 1, 3, 1, ?, ?, 0, ?, ?, ?, 1)",
			[$nowStr, $mbId, ($grecId ?: $giftId), $pts, $pts, $newBal, "抽獎/禮遇取得獎項：{$gift['gift_title']}"]
		);
	}


	// 2. 若包含實體商品 -> 自動建立 $0 出貨訂單進入物流流程（ord_status = 2 已付款待出貨）
	if ($hasPhysical && !empty($physItems)) {
		$ordNo = 'GFT-' . date('YmdHis') . '-' . str_pad((string)mt_rand(1, 999), 3, '0', STR_PAD_LEFT);
		DB->insert('fsl_orders', [
			'ord_no'       => $ordNo,
			'mb_id'        => $mbId,
			'ord_subtotal' => 0,
			'ord_discount' => 0,
			'ord_pts_used' => 0,
			'ord_total'    => 0,
			'ord_currency' => 'TWD',
			'ord_status'   => 2,
			'ord_paid_at'  => $nowStr,
			'ord_note'     => "抽獎實體贈品自動建單（禮品：{$gift['gift_title']}，紀錄 #{$grecId}）"
		]);
		$newOrdId = (int)DB->lastInsertId();
		foreach ($physItems as $pi) {
			DB->insert('fsl_order_items', [
				'ord_id'          => $newOrdId,
				'ordi_type'       => 2,
				'merch_id'        => (int)$pi['merch_id'],
				'ordi_title'      => $pi['merch_title'],
				'ordi_unit_price' => 0,
				'ordi_qty'        => 1,
				'ordi_subtotal'   => 0
			]);
		}
	}

	// 3. 更新項目D狀態：實體獎品設為 0（待領取，待物流到貨簽收）；純虛擬獎品設為 1（已領取）
	$finalStatus = $hasPhysical ? 0 : 1;
	if ($grecId > 0) {
		DB->update('fsl_gift_records', [
			'gift_id'         => $giftId,
			'grec_status'     => $finalStatus,
			'grec_claimed_at' => $nowStr
		], ['grec_id' => $grecId]);
	}

	DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [$giftId]);

	return [
		'ok'          => true,
		'grec_status' => $finalStatus,
		'is_physical' => $hasPhysical,
		'msg'         => $hasPhysical
			? "恭喜獲得實體獎品《{$gift['gift_title']}》！系統已自動建立出貨訂單（狀態：待領取，預計配送到府後轉為已領取）。"
			: "恭喜獲得《{$gift['gift_title']}》！虛擬獎勵已即時完成入帳（狀態：已領取）。"
	];
}

/**
 * 【全站共用 - 批次版】一次發送多位會員站內通知，並自動合併為單一批次同步寄送 HTML 郵件
 *
 * 效能與分流特色：
 * 1. 透過 _fn_resolve_schema_batch() 一次性批次查詢所有會員動態變數（如 {{member_name}}），避免迴圈 N+1 查詢。
 * 2. 逐筆寫入 fsl_notifications（自動轉換純文字）。
 * 3. 若啟用同步郵件，直接將整批名單交由 _fn_email_send_campaign() 統一派發（11~50 人自動啟用 SMTPKeepAlive 單一連線連發；超過 50 人自動寫入 fsl_email_queue 排程佇列），徹底避免大班課程群發超時。
 *
 * @param array  $mbIDs            會員主鍵 ID 陣列，例如 [101, 102, 105]
 * @param string $title            通知標題 / 郵件主旨（若 $contentOrKeycode 為模板代碼，可留空自動帶入 arti_title）
 * @param string $contentOrKeycode 通知內容（支援純文字、HTML 格式，或 fsl_articles.arti_keycode 模板代碼）
 * @param array  $options          選填控制參數：
 *                                 - 'category'    (int)       站內通知分類 no_category（預設 1）
 *                                 - 'context'     (array)     額外查詢上下文 ID，例如 ['sess_id' => 8]
 *                                 - 'vars'        (array)     自訂變數鍵值對，例如 ['quest_title' => '...', 'url' => '...']
 *                                 - 'sync_email'  (bool|null) null=依系統設定 mail_noti_enable 決定；true=強制同步寄信；false=僅發站內通知
 *                                 - 'cta_text'    (string)    信件行動呼籲按鈕文字（選填）
 *                                 - 'cta_url'     (string)    信件行動呼籲按鈕連結（選填）
 *                                 - 'attachments' (array)     同步寄信時的附件陣列（格式同 _fn_email_sending）
 * @return array                   ['ok' => bool, 'noti_count' => int, 'mail_count' => int, 'mail_mode' => string, 'noti_ids' => int[], 'msg' => string]
 *
 * @example
 * // 群發課程提醒給全梯次 80 位學員（自動寫入 80 則站內通知 + 郵件自動進排程佇列不超時）：
 * $res = _fn_send_member_noti_batch(
 *     $studentMbIds,
 *     '【開課行前提醒】明日準時線上相見！',
 *     '親愛的 {{member_name}} 學員您好，您報名的《{{session_course_title}}》將於明日 {{session_startdate}} 開課。',
 *     [
 *         'category' => 2,
 *         'context'  => ['sess_id' => $sessId],
 *         'cta_text' => '前往我的專屬課程',
 *         'cta_url'  => 'https://5seasonlife.com'
 *     ]
 * );
 */
function _fn_send_member_noti_batch(array $mbIDs, string $title, string $contentOrKeycode, array $options = []): array
{
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $mbIDs), fn($id) => $id > 0)));
    if (empty($cleanIds)) {
        return ['ok' => false, 'noti_count' => 0, 'mail_count' => 0, 'mail_mode' => 'none', 'noti_ids' => [], 'msg' => '無有效的目標會員 ID'];
    }

    // 確保載入 email.inc.php
    $emailInc = __DIR__ . '/email.inc.php';
    if (!function_exists('_fn_email_sending') && is_file($emailInc)) {
        require_once $emailInc;
    }

    // 1. 解析是否為 arti_keycode 模板代碼，並還原跳脫字元
    if (function_exists('_fn_email_resolve_template_keycode')) {
        $tplRes    = _fn_email_resolve_template_keycode($title, $contentOrKeycode);
        $baseTitle = trim($tplRes['subject']);
        $baseHtml  = $tplRes['body'];
    } else {
        $baseTitle = trim(stripslashes($title));
        $baseHtml  = stripslashes($contentOrKeycode);
    }

    // 2. 一次性批次解析所有目標會員的動態變數（僅查詢實際有用到的資料表與欄位）
    $customVars   = isset($options['vars']) && is_array($options['vars']) ? $options['vars'] : [];
    $extraContext = isset($options['context']) && is_array($options['context']) ? $options['context'] : [];
    $mergedCustom = array_merge(['url' => 'https://www.5seasonlife.com/courses'], $customVars);

    $recordsContext = [];
    foreach ($cleanIds as $mid) {
        $recordsContext[] = array_merge($extraContext, ['mb_id' => $mid]);
    }

    $markers        = [];
    $resolvedRows   = [];
    $customMarkers  = [];
    $customReplaces = [];

    if (function_exists('_fn_resolve_schema_batch')) {
        $batchVars      = _fn_resolve_schema_batch([$baseTitle, $baseHtml], $recordsContext, $extraContext, $mergedCustom);
        $markers        = $batchVars['markers'] ?? [];
        $resolvedRows   = $batchVars['rows'] ?? [];
        $customMarkers  = $batchVars['custom_markers'] ?? [];
        $customReplaces = $batchVars['custom_replaces'] ?? [];
    }

    // 先套用共用自訂變數
    $tplTitleWithCustom = !empty($customMarkers) ? str_replace($customMarkers, $customReplaces, $baseTitle) : $baseTitle;
    $tplHtmlWithCustom  = !empty($customMarkers) ? str_replace($customMarkers, $customReplaces, $baseHtml) : $baseHtml;

    // 3. 逐筆轉換純文字並寫入 fsl_notifications
    $category    = (int)($options['category'] ?? 1);
    $insertedIds = [];

    foreach ($cleanIds as $idx => $mid) {
        $rowVals  = $resolvedRows[$idx] ?? [];
        $curTitle = (!empty($markers) && !empty($rowVals)) ? str_replace($markers, $rowVals, $tplTitleWithCustom) : $tplTitleWithCustom;
        $curHtml  = (!empty($markers) && !empty($rowVals)) ? str_replace($markers, $rowVals, $tplHtmlWithCustom) : $tplHtmlWithCustom;

        if (function_exists('_fn_email_html_to_alttext')) {
            $plainContent = _fn_email_html_to_alttext($curHtml);
        } else {
            $plainText    = preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', "\n", $curHtml);
            $plainContent = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags((string)$plainText), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        $insertData = [
            'mb_id'       => $mid,
            'no_category' => $category,
            'no_title'    => $curTitle,
            'no_content'  => $plainContent,
            'no_minlvl'   => (int)($options['min_lvl'] ?? 0)
        ];
        if (!empty($options['no_link'])) {
            $insertData['no_link'] = trim((string)$options['no_link']);
        }

        $notiId = DB->insert('fsl_notifications', $insertData);
		
        if ($notiId) {
            $insertedIds[] = (int)$notiId;
        }
    }

    $notiCount = count($insertedIds);
    if ($notiCount === 0) {
        return ['ok' => false, 'noti_count' => 0, 'mail_count' => 0, 'mail_mode' => 'none', 'noti_ids' => [], 'msg' => '寫入 fsl_notifications 失敗'];
    }

    // 4. 判斷是否需同步寄送相同內容的 HTML 郵件（交由 _fn_email_send_campaign 統一進行 SMTP 連線複用或自動入佇列）
    $syncEmailOption = $options['sync_email'] ?? null;
    if ($syncEmailOption !== null) {
        $shouldSendMail = (bool)$syncEmailOption;
    } else {
        $cfgVal         = function_exists('get_config_value') ? get_config_value('mail_noti_enable', 'value', '0') : '0';
        $shouldSendMail = in_array(strtolower(trim((string)$cfgVal)), ['1', 'true', 'yes', 'on'], true);
    }

    $mailCount = 0;
    $mailMode  = 'disabled';
    $mailNote  = '未啟用同步郵件';

    if ($shouldSendMail && function_exists('_fn_email_send_campaign')) {
        $wrappedEmailHtml = function_exists('_fn_email_wrap_brand_layout')
            ? _fn_email_wrap_brand_layout($baseHtml, $baseTitle, [
                'cta_text' => $options['cta_text'] ?? '',
                'cta_url'  => $options['cta_url'] ?? ''
            ])
            : $baseHtml;

        $campRes = _fn_email_send_campaign([
            'subject'        => $baseTitle,
            'body'           => $wrappedEmailHtml,
            'wrap_brand'     => false, // 上方已帶 cta_text 包裝完成
            'filter_members' => $cleanIds,
            'sess_id'        => (int)($extraContext['sess_id'] ?? 0),
            'custom_vars'    => $mergedCustom,
            'attachments'    => (array)($options['attachments'] ?? [])
        ]);

        $mailCount = (int)($campRes['successCount'] ?? 0);
        $mailMode  = (string)($campRes['mode'] ?? 'now');
        if ($mailCount > 0) {
            $mailNote = ($mailMode === 'queue')
                ? "已寫入 Email 排程佇列（共 {$mailCount} 封）"
                : "同步郵件已發送（共 {$mailCount} 封）";
        } else {
            // 優先讀取 details 第一筆的具體原因（例如：尚未填寫 Email / Email 格式不合法 / SMTP 錯誤訊息）
            $firstErr = $campRes['details'][0]['msg'] ?? '';
            $mailNote = $firstErr !== '' ? $firstErr : ($campRes['msg'] ?? '無有效收件信箱或寄信失敗');
        }

    }

    return [
        'ok'         => true,
        'noti_count' => $notiCount,
        'mail_count' => $mailCount,
        'mail_mode'  => $mailMode,
        'noti_ids'   => $insertedIds,
        'msg'        => "站內通知已寫入 {$notiCount} 則｜{$mailNote}"
    ];
}

/**
 * 【全站共用 - 單筆快捷版】發送單一會員站內通知，並依系統設定自動同步寄送 HTML 郵件
 * 底層直接呼叫 _fn_send_member_noti_batch()，保持原有回傳結構完全相容。
 *
 * @param int    $mbID             會員主鍵 ID
 * @param string $title            通知標題 / 郵件主旨
 * @param string $contentOrKeycode 通知內容或 arti_keycode 模板代碼
 * @param array  $options          選填控制參數（同 _fn_send_member_noti_batch）
 * @return array                   ['ok' => bool, 'noti_id' => int, 'mail_sent' => bool, 'msg' => string]
 */
function _fn_send_member_noti(int $mbID, string $title, string $contentOrKeycode, array $options = []): array
{
    $res = _fn_send_member_noti_batch([$mbID], $title, $contentOrKeycode, $options);
    return [
        'ok'        => !empty($res['ok']),
        'noti_id'   => (int)($res['noti_ids'][0] ?? 0),
        'mail_sent' => ((int)($res['mail_count'] ?? 0) > 0),
        'msg'       => (string)($res['msg'] ?? '')
    ];
}

/**
 * 讀取全站動態變數 JSON 規格檔（共用 5sladmin/jsonFiles/email_vars_schema.json）
 *
 * @return array
 */
function _fn_get_dynamic_var_schema(): array
{
    $jsonPath = __DIR__ . '/../jsonFiles/email_vars_schema.json';
    if (function_exists('_fn_getCachedJsonData')) {
        $data = _fn_getCachedJsonData($jsonPath);
        return is_array($data) ? $data : [];
    }
    if (!is_file($jsonPath)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($jsonPath), true);
    return is_array($data) ? $data : [];
}

/**
 * 【底層核心引擎】按需掃描字串中的 {{變數}}，並對資料庫執行「單次批次查詢」解析出對應值
 *
 * @param array $texts          要掃描的字串陣列（例如 [$subject, $body] 或 [$chatMsg]）
 * @param array $recordsContext 多筆對象的上下文陣列（每筆可帶 mb_id、sess_id、fallback_name 等）
 * @param array $globalContext  共用活動上下文（例如 ['sess_id' => 12]）
 * @param array $customVars     額外手動自訂變數（例如 ['url' => '...', 'bot_reply' => '...']）
 * @return array                ['markers' => string[], 'rows' => array[], 'custom_markers' => string[], 'custom_replaces' => string[]]
 */
function _fn_resolve_schema_batch(array $texts, array $recordsContext, array $globalContext = [], array $customVars = []): array
{
    $schema = _fn_get_dynamic_var_schema();
    $dbObj  = defined('DB') ? constant('DB') : ($GLOBALS['DB'] ?? null);

    // 1. 掃描所有傳入字串中實際出現的 {{var_name}}
    $combinedText = implode(' ', $texts);
    preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/', $combinedText, $matches);
    $usedVars = array_values(array_unique($matches[1] ?? []));

    // 建立「變數全名 => 規格定義」反查表
    $tokenSpecMap = [];
    foreach ($schema as $groupKey => $groupCfg) {
        if (strpos((string)$groupKey, '_') === 0) continue;
        $meta   = $groupCfg['_meta'] ?? [];
        $fields = $groupCfg['fields'] ?? [];
        foreach ($fields as $subKey => $fieldCfg) {
            $fullVarName                = (($meta['type'] ?? '') === 'system') ? $subKey : ($groupKey . $subKey);
            $tokenSpecMap[$fullVarName] = [
                'group' => $groupKey,
                'meta'  => $meta,
                'field' => $fieldCfg
            ];
        }
    }

    // 2. 篩選出本次真正有用到的系統變數與資料表欄位
    $neededSystem   = [];
    $neededDbGroups = [];

    foreach ($usedVars as $varName) {
        if (!isset($tokenSpecMap[$varName])) {
            continue;
        }
        $spec = $tokenSpecMap[$varName];
        if (($spec['meta']['type'] ?? '') === 'system') {
            $neededSystem[$varName] = $spec['field'];
        } elseif (($spec['meta']['type'] ?? '') === 'db') {
            $g = $spec['group'];
            if (!isset($neededDbGroups[$g])) {
                $neededDbGroups[$g] = [
                    'meta' => $spec['meta'],
                    'vars' => []
                ];
            }
            $neededDbGroups[$g]['vars'][$varName] = $spec['field'];
        }
    }

    // 3. 針對每個有用到的資料表執行僅一次的批次查詢
    $dbDataCache = [];

    if ($dbObj && !empty($neededDbGroups)) {
        foreach ($neededDbGroups as $gKey => $gInfo) {
            $meta      = $gInfo['meta'];
            $table     = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($meta['table'] ?? ''));
            $alias     = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($meta['alias'] ?? ''));
            $pk        = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($meta['pk'] ?? ''));
            $ctxKey    = (string)($meta['context_key'] ?? $pk);
            $joins     = (array)($meta['joins'] ?? []);
            $pkColExpr = $alias !== '' ? "{$alias}.{$pk}" : $pk;

            if ($table === '' || $pk === '') continue;

            $targetIds = [];
            if (isset($globalContext[$ctxKey]) && (int)$globalContext[$ctxKey] > 0) {
                $targetIds[] = (int)$globalContext[$ctxKey];
            }
            foreach ($recordsContext as $rec) {
                if (isset($rec[$ctxKey]) && (int)$rec[$ctxKey] > 0) {
                    $targetIds[] = (int)$rec[$ctxKey];
                }
            }
            $targetIds = array_values(array_unique($targetIds));
            if (empty($targetIds)) continue;

            $selectCols = ["{$pkColExpr} AS _pk_id"];
            foreach ($gInfo['vars'] as $vName => $fCfg) {
                $rawCol = trim((string)($fCfg['col'] ?? ''));
                if ($rawCol === '' || !preg_match('/^[a-zA-Z0-9_.]+$/', $rawCol)) continue;
                $selectCols[] = "{$rawCol} AS `{$vName}`";
            }

            $fromClause = $alias !== '' ? "`{$table}` {$alias}" : "`{$table}`";
            $joinSql    = !empty($joins) ? (' ' . implode(' ', $joins)) : '';
            $ph         = implode(',', array_fill(0, count($targetIds), '?'));
            $sql        = "SELECT " . implode(', ', $selectCols) . " FROM {$fromClause}{$joinSql} WHERE {$pkColExpr} IN ({$ph})";

            $rows = $dbObj->query($sql, $targetIds) ?: [];
            foreach ($rows as $r) {
                $dbDataCache[$gKey][(int)$r['_pk_id']] = $r;
            }
        }
    }

    // 4. 處理手動傳入的自訂變數（自動補齊 url 協定）
    $customMarkers  = [];
    $customReplaces = [];
    foreach ($customVars as $varKey => $varVal) {
        $cleanKey = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$varKey);
        if ($cleanKey === '') continue;
        $valStr = trim((string)$varVal);
        if (stripos($cleanKey, 'url') !== false && $valStr !== '' && !preg_match('#^https?://#i', $valStr)) {
            $valStr = 'https://' . ltrim($valStr, '/');
        }
        $customMarkers[]  = '{{' . $cleanKey . '}}';
        $customReplaces[] = $valStr;
    }

    // 5. 組裝佔位符陣列與逐筆替換值陣列
    $markers = [];
    foreach ($neededSystem as $vName => $fCfg) {
        $markers[] = '{{' . $vName . '}}';
    }
    foreach ($neededDbGroups as $gKey => $gInfo) {
        foreach ($gInfo['vars'] as $vName => $fCfg) {
            $markers[] = '{{' . $vName . '}}';
        }
    }

    $resolvedRows = [];
    foreach ($recordsContext as $rec) {
        $rowVals = [];

        foreach ($neededSystem as $vName => $fCfg) {
            $rowVals[] = date((string)($fCfg['format'] ?? 'Y-m-d'));
        }

        foreach ($neededDbGroups as $gKey => $gInfo) {
            $ctxKey = (string)($gInfo['meta']['context_key'] ?? $gInfo['meta']['pk']);
            $recId  = (int)($rec[$ctxKey] ?? $globalContext[$ctxKey] ?? 0);
            $dbRow  = ($recId > 0 && isset($dbDataCache[$gKey][$recId])) ? $dbDataCache[$gKey][$recId] : null;

            foreach ($gInfo['vars'] as $vName => $fCfg) {
                $rawVal = ($dbRow && array_key_exists($vName, $dbRow)) ? $dbRow[$vName] : null;

                if ($rawVal !== null && $rawVal !== '' && !empty($fCfg['decode']) && function_exists('_fn_safe_dec_name')) {
                    $rawVal = _fn_safe_dec_name((string)$rawVal);
                }

                if ($rawVal === null || trim((string)$rawVal) === '') {
                    if ($vName === 'member_name' && !empty($rec['fallback_name'])) {
                        $finalVal = (string)$rec['fallback_name'];
                    } elseif ($vName === 'member_email' && !empty($rec['fallback_email'])) {
                        $finalVal = (string)$rec['fallback_email'];
                    } else {
                        $finalVal = (string)($fCfg['default'] ?? '');
                    }
                } else {
                    $strVal = trim((string)$rawVal);
                    if (!empty($fCfg['text']) && is_array($fCfg['text']) && isset($fCfg['text'][$strVal])) {
                        $finalVal = (string)$fCfg['text'][$strVal];
                    } else {
                        $prefix   = (string)($fCfg['prefix'] ?? '');
                        $finalVal = $prefix . $strVal;
                    }
                }

                $rowVals[] = $finalVal;
            }
        }

        $resolvedRows[] = $rowVals;
    }

    return [
        'markers'         => $markers,
        'rows'            => $resolvedRows,
        'custom_markers'  => $customMarkers,
        'custom_replaces' => $customReplaces
    ];
}

/**
 * 【單一字串渲染助手】專供聊天室、機器人自動回覆、雙向訊息即時替換 {{...}} 變數
 *
 * @param string $text       含有 {{...}} 佔位符的原始訊息字串
 * @param array  $context    查詢上下文 ID（例如 ['mb_id' => 105] 或 ['mb_id' => 105, 'sess_id' => 8]）
 * @param array  $customVars 額外自訂變數鍵值對（例如 ['ticket_no' => 'CS-009']）
 * @return string            替換完成後的最終字串
 *
 * @example
 * // 聊天室 / 機器人自動回覆範例：
 * $reply = _fn_render_dynamic_text(
 *     '嗨 {{member_name}}（{{member_level}}），您目前共有 {{member_points}} 點紅利，客服單號：{{ticket_no}}',
 *     ['mb_id' => $currentMbId],
 *     ['ticket_no' => 'CS-20261226']
 * );
 */
function _fn_render_dynamic_text(string $text, array $context = [], array $customVars = []): string
{
    if ($text === '' || strpos($text, '{{') === false) {
        return $text;
    }

    $resolved = _fn_resolve_schema_batch([$text], [$context], $context, $customVars);

    if (!empty($resolved['custom_markers'])) {
        $text = str_replace($resolved['custom_markers'], $resolved['custom_replaces'], $text);
    }
    if (!empty($resolved['markers']) && !empty($resolved['rows'][0])) {
        $text = str_replace($resolved['markers'], $resolved['rows'][0], $text);
    }

    return $text;
}






