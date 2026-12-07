<?php
/**
 * Shared JSON helpers for public account-query API (Moodle 3.10 / PHP 7.2).
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Send JSON and exit.
 *
 * @param array $payload
 * @param int $httpstatus
 */
function local_tm_certification_api_json(array $payload, $httpstatus = 200) {
    if (!isset($payload['apiVersion'])) {
        $payload['apiVersion'] = \local_tm_certification\account_query_service::API_VERSION;
    }
    http_response_code((int)$httpstatus);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo json_encode($payload);
    exit;
}

/**
 * Merge JSON body fields into locals; inject sesskey into $_POST when needed.
 *
 * @param array $fields map name => PARAM_* constant or 'raw'
 * @return array
 */
function local_tm_certification_api_read_input(array $fields) {
    $out = [];
    foreach ($fields as $name => $type) {
        if ($type === 'raw') {
            $out[$name] = optional_param($name, '', PARAM_RAW_TRIMMED);
        } else {
            $out[$name] = optional_param($name, '', $type);
        }
    }

    $contenttype = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    if (stripos($contenttype, 'application/json') !== false) {
        $json = json_decode(file_get_contents('php://input'), true);
        if (is_array($json)) {
            foreach ($fields as $name => $type) {
                if ((!isset($out[$name]) || $out[$name] === '') && array_key_exists($name, $json)) {
                    if ($type === 'raw') {
                        $out[$name] = trim((string)$json[$name]);
                    } else {
                        $out[$name] = clean_param($json[$name], $type);
                    }
                }
            }
            if (isset($json['sesskey']) && !optional_param('sesskey', '', PARAM_RAW)) {
                $_POST['sesskey'] = clean_param($json['sesskey'], PARAM_RAW);
            }
        }
    }
    return $out;
}

/**
 * Validate sesskey; on failure emit JSON error (does not throw HTML).
 *
 * @return void
 */
function local_tm_certification_api_require_sesskey() {
    if (!confirm_sesskey()) {
        local_tm_certification_api_json([
            'ok' => false,
            'code' => 'sesskey_invalid',
            'message' => get_string('acctquery_err_sesskey_invalid', 'local_tm_certification'),
            'resultCount' => 0,
            'results' => [],
        ], 403);
    }
}
