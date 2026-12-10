<?php
// Rights Manager - CSV reports (administrators only): what = resources, people, records
include '../../../include/db.php';
include '../../../include/authenticate.php';
require_once dirname(__FILE__, 2) . '/include/report.php';

if (!checkperm('a')) {
    http_response_code(403);
    exit($lang['error-permissiondenied']);
}
$str  = function ($v) { return is_string($v) ? trim($v) : ''; };
$what = $str($_GET['what'] ?? '');
if (!rights_manager_ready() || !in_array($what, array('resources', 'people', 'records'), true)) {
    http_response_code(400);
    exit('Unknown report');
}
set_time_limit(0);
$sep = $str($_GET['sep'] ?? '') === 'semicolon' ? ';' : ',';
rights_manager_log('Report: ' . $what . ' (CSV)');
rights_manager_memo_start();

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="rights-' . $what . '-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF"); // Excel recognises UTF-8 by this mark
if ($what === 'resources') {
    rights_manager_csv_resources($out, $sep, $str($_GET['status'] ?? ''), $str($_GET['why'] ?? ''), (int) $str($_GET['folder'] ?? ''));
} elseif ($what === 'people') {
    rights_manager_csv_people($out, $sep);
} else {
    rights_manager_csv_records($out, $sep);
}
fclose($out);
