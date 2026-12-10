<?php
// Rights Manager - warning or block for downloads and sharing, by rights status (since 1.02).
// The status is calculated at the moment of the download, so a consent withdrawn a minute ago counts.
require_once __DIR__ . '/functions.php';

// Visitor of an external share (not somebody who is signed in and opens a share)
function rights_manager_external()
{
    return (string) ($GLOBALS['k'] ?? '') !== '' && empty($GLOBALS['internal_share_access']);
}

// Is there anything to check? $what: download, share
function rights_manager_limits($what)
{
    $config = rights_manager_config();
    $modes  = array_filter($config[$what], function ($m) { return $m === 'warn' || $m === 'block'; });
    // an external share uses the group of the person who shared: exceptions are only for people who are signed in
    $free   = !rights_manager_external() && in_array((int) ($GLOBALS['usergroup'] ?? 0), array_map('intval', $config['free_groups']), true);
    return $modes && !$free && rights_manager_ready() ? $modes : array();
}

// array(block => [ref => reasons as text], warn => [ref => reasons as text])
function rights_manager_protect($what, array $refs)
{
    $out   = array('block' => array(), 'warn' => array());
    $modes = rights_manager_limits($what);
    if (!$modes || !$refs) {
        return $out;
    }
    $labels = rights_manager_reasons();
    foreach (array_chunk($refs, 500) as $part) {
        foreach (rights_manager_calculate($part) as $ref => $s) {
            if (isset($modes[$s[0]])) {
                $out[$modes[$s[0]]][$ref] = implode(', ', array_map(function ($c) use ($labels) { return $labels[$c]; }, $s[1]));
            }
        }
    }
    return $out;
}

// One sentence for the user. Visitors of a share do not see the reasons.
function rights_manager_protect_text($what, $mode, array $found)
{
    $n     = count($found);
    $first = (string) reset($found);
    $act   = $what === 'share' ? 'Sharing' : 'Download';
    if ($n === 1) {
        $why = rights_manager_external() || $first === '' ? '' : ' (' . $first . ')';
        $obj = $what === 'share' ? 'resource ' . array_key_first($found) : 'this resource';
    } else {
        $why = rights_manager_external() ? '' : ' (resources ' . implode(', ', array_slice(array_keys($found), 0, 10)) . ($n > 10 ? ' ...' : '') . ')';
        $obj = $n . ' resources';
    }
    if ($mode === 'block') {
        return $act . ' is blocked: the rights to ' . $obj . ' are not in order' . $why . '.' . (rights_manager_external() ? ' Please contact the person who sent you the link.' : '');
    }
    return 'Please note: the rights to ' . $obj . ' are not complete or end soon' . $why . '. Check them before use.';
}

// Ends the request with an explanation
function rights_manager_deny($text)
{
    if (getval('ajax', '') !== '') {
        error_alert($text, true, 200); // 200: the same as ResourceSpace does, so that "back" works
        exit();
    }
    http_response_code(403);
    $rights_manager_text = htmlspecialchars($text, ENT_QUOTES);
    extract($GLOBALS, EXTR_SKIP); // header.php and footer.php expect the variables of a page
    include rights_manager_rs_include('header.php');
    echo '<div class="BasicsBox"><h1>Not available</h1><p>' . $rights_manager_text . '</p></div>';
    include rights_manager_rs_include('footer.php');
    exit();
}

// ResourceSpace's include folder, also when this plugin is in filestore/plugins
function rights_manager_rs_include($file)
{
    return dirname((new ReflectionFunction('get_resource_access'))->getFileName()) . '/' . $file;
}

// Resources of a shared collection; a featured collection is shared with everything below it
function rights_manager_collection_resources($collection)
{
    $refs = rights_manager_subtree($collection) ?: array((int) $collection);
    return rights_manager_ints(ps_array(
        'SELECT DISTINCT resource AS `value` FROM collection_resource WHERE resource > 0 AND collection IN (' . ps_param_insert(count($refs)) . ')',
        ps_param_fill($refs, 'i')
    ));
}

// Pages for sharing: called after the user was identified and before the page works.
// The page itself stays available, because existing shares are managed there.
function rights_manager_check_share($page)
{
    if (!rights_manager_limits('share')) {
        return;
    }
    $ref   = (int) getval('ref', 0, true);
    $found = $ref > 0 ? rights_manager_protect('share', strpos($page, 'collection_') === 0 ? rights_manager_collection_resources($ref) : array($ref)) : array('block' => array(), 'warn' => array());
    $saves = getval('generateurl', '') !== '' || getval('editexternalurl', '') !== '' || getval('save', '') !== '';
    if ($found['block'] && $saves) {
        rights_manager_deny(rights_manager_protect_text('share', 'block', $found['block']));
    }
    $mode = $found['block'] ? 'block' : 'warn';
    if ($found[$mode] && !$saves && getval('deleteaccess', '') === '') {
        // shown by footer.php when the page opens
        $GLOBALS['onload_message'] = array('title' => 'Rights', 'text' => htmlspecialchars(rights_manager_protect_text('share', $mode, $found[$mode]), ENT_QUOTES));
    }
}

// Stops the download of one resource if its status is set to "block"
function rights_manager_check_download($ref)
{
    if ((int) $ref > 0 && rights_manager_limits('download')) {
        $found = rights_manager_protect('download', array((int) $ref));
        if ($found['block']) {
            rights_manager_deny(rights_manager_protect_text('download', 'block', $found['block']));
        }
    }
}
