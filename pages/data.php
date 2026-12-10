<?php
// Rights Manager - JSON for the options page (administrators only)
//   POST what=preview  what an assignment would do
//   POST what=rows     rows of the collections of one person (pages People and Faces)
//   POST what=folders  window "Assign": collections of people; what=people: people in collections
//   GET  what=name     file name of a resource with the settings in the request
//   POST what=metadata writes metadata for a person, a few seconds per request
//   POST what=work     does a few seconds of open work (the form token is checked by authenticate.php)
include '../../../include/db.php';
include '../../../include/authenticate.php';
require_once dirname(__FILE__, 2) . '/include/filename.php';
require_once dirname(__FILE__, 2) . '/include/people.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (!checkperm('a')) {
    http_response_code(403);
    exit(json_encode(array('error' => 'Permission denied')));
}

// "12,15" => numbers, at most 500
$list = function ($name) {
    return array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', is_string($_POST[$name] ?? null) ? $_POST[$name] : ''))))), 0, 500);
};
$what = is_string($_REQUEST['what'] ?? null) ? $_REQUEST['what'] : '';
if (!rights_manager_ready()) {
    http_response_code(409);
    $out = array('error' => 'Reload the page');
} elseif ($what === 'preview' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $kind   = is_string($_POST['kind'] ?? null) ? $_POST['kind'] : '';
    $record = is_string($_POST['record'] ?? null) ? (int) $_POST['record'] : 0;
    $out    = $kind === 'person'
        ? rights_manager_preview('consent', 'person', $list('people'), $record, ($_POST['where'] ?? '') === 'all' ? array(0) : $list('folders'))
        : rights_manager_preview($kind === 'license' ? 'license' : 'consent', 'folder', $list('folders'), $record);
} elseif ($what === 'rows' && $_SERVER['REQUEST_METHOD'] === 'POST' && rights_manager_sources()['faces']) {
    $out = array('html' => implode('', array_map('rights_manager_person_rows', array_slice($list('people'), 0, 1))));
} elseif ($what === 'folders' && $_SERVER['REQUEST_METHOD'] === 'POST' && rights_manager_sources()['faces']) {
    $out = array('html' => rights_manager_pick_folders($list('people'), !empty($_POST['all'])));
} elseif ($what === 'people' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $folders = $list('folders');
    list($html, $count, $unknown) = rights_manager_pick_people($folders);
    $out = array('html' => $html, 'count' => $count, 'unknown' => $unknown, 'url' => rights_manager_page_url(array('tab' => 'faces', 'show' => 'unknown', 'folder' => count($folders) === 1 ? $folders[0] : 0)));
} elseif ($what === 'name' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $out = rights_manager_name_preview(is_string($_GET['resource'] ?? null) ? (int) $_GET['resource'] : 0, rights_manager_name_input($_GET));
} elseif ($what === 'metadata' && $_SERVER['REQUEST_METHOD'] === 'POST' && rights_manager_sources()['faces']) {
    require_once dirname(__FILE__, 2) . '/include/faces.php';
    set_time_limit(120);
    $in = array();
    foreach (array('person', 'field', 'value', 'mode', 'scope', 'after') as $k2) {
        $in[$k2] = is_string($_POST[$k2] ?? null) ? $_POST[$k2] : '';
    }
    $out = rights_manager_meta_step($in, 4);
} elseif ($what === 'work' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    set_time_limit(120);
    $worked = rights_manager_work(4);
    $out    = rights_manager_left() + array('busy' => !$worked);
} else {
    http_response_code(400);
    $out = array('error' => 'Unknown request');
}
echo json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE);
