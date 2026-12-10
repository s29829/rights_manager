<?php
// pages/collection_download.php: blocked resources are left out of the archive
function HookRights_managerCollection_downloadModifycollectiondownload()
{
    require_once dirname(__FILE__, 2) . '/include/protect.php';
    if (!is_array($GLOBALS['result'] ?? null) || !$GLOBALS['result'] || !rights_manager_limits('download')) {
        return;
    }
    $found = rights_manager_protect('download', rights_manager_ints(array_column($GLOBALS['result'], 'ref')));
    $GLOBALS['rights_manager_found'] = $found;
    if ($found['block']) {
        // changed here and not by a return value: ResourceSpace would merge it with the lists of other plugins
        $GLOBALS['result'] = array_values(array_filter($GLOBALS['result'], function ($r) use ($found) { return !isset($found['block'][(int) $r['ref']]); }));
        if (!$GLOBALS['result']) {
            rights_manager_deny(rights_manager_protect_text('download', 'block', $found['block']));
        }
    }
}

// Note in the form with the download options
function HookRights_managerCollection_downloadCollectiondownloadmessage()
{
    $found = $GLOBALS['rights_manager_found'] ?? array('block' => array(), 'warn' => array());
    if ($found['block']) {
        echo '<div class="Question"><p><b>Rights:</b> ' . count($found['block']) . ' resource(s) are left out. ' . htmlspecialchars(rights_manager_protect_text('download', 'block', $found['block']), ENT_QUOTES) . '</p></div>';
    }
    if ($found['warn']) {
        echo '<div class="Question"><p><b>Rights:</b> ' . htmlspecialchars(rights_manager_protect_text('download', 'warn', $found['warn']), ENT_QUOTES) . '</p></div>';
    }
}
