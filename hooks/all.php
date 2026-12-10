<?php
// Function name format: Hook + <plugin> + <page> + <hook name>

// Resources added to or removed from a collection follow the rules of its featured collection.
// ResourceSpace calls these hooks BEFORE it changes collection_resource, so the work is done at the
// end of the request. Anything not caught here is corrected by the cron.
function HookRights_managerAllAddtocollectionsuccess($resourceId = 0, $collectionId = 0)
{
    rights_manager_queue_resource($resourceId, $collectionId);
}

function HookRights_managerAllRemovefromcollectionsuccess($resourceId = 0, $collectionId = 0)
{
    rights_manager_queue_resource($resourceId, $collectionId);
}

function rights_manager_queue_resource($resource, $collection)
{
    static $featured = array();
    $collection = (int) $collection;
    if (!isset($featured[$collection])) {
        $featured[$collection] = (int) ps_value('SELECT type AS `value` FROM collection WHERE ref = ?', array('i', $collection), 0) === COLLECTION_TYPE_FEATURED;
    }
    if (!$featured[$collection] || (int) $resource <= 0) {
        return;
    }
    if (!isset($GLOBALS['rights_manager_queue'])) {
        $GLOBALS['rights_manager_queue'] = array();
        register_shutdown_function('rights_manager_run_queue');
    }
    $GLOBALS['rights_manager_queue'][(int) $resource] = true;
}

function rights_manager_run_queue()
{
    require_once dirname(__FILE__, 2) . '/include/functions.php';
    $refs = array_keys($GLOBALS['rights_manager_queue'] ?? array());
    if (!$refs || !rights_manager_ready()) {
        return;
    }
    foreach (array_chunk($refs, RIGHTS_MANAGER_CHUNK) as $part) {
        rights_manager_sync_resources($part);
    }
}

// ResourceSpace cron (batch/cron.php): finishes open work; checks everything again once a day
// (new faces and names, expired dates)
function HookRights_managerAllCron()
{
    require_once dirname(__FILE__, 2) . '/include/functions.php';
    rights_manager_install();
    if (rights_manager_full_due()) {
        rights_manager_start_full();
    }
    if (!rights_manager_work(600)) {
        echo 'Rights Manager: already working' . PHP_EOL;
        return;
    }
    $left = rights_manager_left();
    if ($left['rules'] + $left['resources'] === 0) {
        require_once dirname(__FILE__, 2) . '/include/report.php';
        if (rights_manager_digest()) {
            echo 'Rights Manager: summary sent' . PHP_EOL;
        }
    }
    echo 'Rights Manager: ' . $left['rules'] . ' rule(s) and ' . $left['resources'] . ' resource(s) left' . PHP_EOL;
}

// Name of a downloaded file (get_download_filename(), also for the files in a collection archive)
function HookRights_managerAllDownloadfilenamealt($ref = 0, $size = '', $alternative = -1, $ext = '')
{
    if ((int) $ref <= 0) {
        return null; // ResourceSpace also calls this hook without a resource
    }
    require_once dirname(__FILE__, 2) . '/include/filename.php';
    if (($GLOBALS['pagename'] ?? '') === 'convert') {
        rights_manager_check_download($ref); // Format Chooser in an external share: no other hook there
    }
    return rights_manager_download_name($ref, $size, $alternative, $ext);
}

// End of authenticate.php: the user is known, the page has not started to work yet
function HookRights_managerAllHandleuserref()
{
    $page = (string) ($GLOBALS['pagename'] ?? '');
    if (in_array($page, array('resource_share', 'resource_email', 'collection_share', 'collection_email'), true)) {
        require_once dirname(__FILE__, 2) . '/include/protect.php';
        rights_manager_check_share($page);
    } elseif ($page === 'convert' || ($page === 'crop' && getval('saveaction', '') === 'download')) {
        // Format Chooser and Transform make their own files
        require_once dirname(__FILE__, 2) . '/include/protect.php';
        rights_manager_check_download((int) getval('ref', 0, true));
    }
}

// Script for the warning before a download; only when a limit for downloads is switched on
function HookRights_managerAllAdditionalheaderjs()
{
    require_once dirname(__FILE__, 2) . '/include/protect.php';
    if (array_diff(rights_manager_config()['download'], array('off'))) {
        $nonce = !empty($GLOBALS['CSP_nonce']) ? ' nonce="' . htmlspecialchars($GLOBALS['CSP_nonce'], ENT_QUOTES) . '"' : '';
        echo '<script' . $nonce . ' src="' . htmlspecialchars(get_plugin_path('rights_manager', true) . '/assets/download.js?v=' . filemtime(dirname(__FILE__, 2) . '/assets/download.js'), ENT_QUOTES) . '"></script>' . "\n";
    }
    return false;
}
