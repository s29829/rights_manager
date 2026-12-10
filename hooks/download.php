<?php
// pages/download.php: called when the file is known and before anything is sent or logged
function HookRights_managerDownloadModifydownloadpath()
{
    $size = trim((string) getval('size', ''));
    $ref  = (int) ($GLOBALS['ref'] ?? 0);
    if ((string) getval('userfile', '') !== '') {
        // a file made for the user: converted or cropped picture. Collections were checked when the archive
        // was requested; there $ref is the number of the user.
        if (strpos((string) ($GLOBALS['downloadkey'] ?? ''), 'Col') === 0 || ($GLOBALS['ext'] ?? '') === 'csv') {
            return;
        }
    } elseif ((string) getval('noattach', '') !== '') {
        // shown in the browser: previews are always allowed, the original file is not
        if ($size !== '' || getval('tile_region', 0, true) == 1) {
            return;
        }
        $original = strtolower((string) ($GLOBALS['resource_data']['file_extension'] ?? ''));
        if ((int) getval('alternative', -1, true) <= 0 && strtolower((string) ($GLOBALS['ext'] ?? '')) !== $original) {
            return;
        }
    }
    require_once dirname(__FILE__, 2) . '/include/protect.php';
    rights_manager_check_download($ref);
}
