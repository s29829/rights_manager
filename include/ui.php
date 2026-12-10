<?php
// Rights Manager - small pieces of HTML and the lists of the options page
require_once __DIR__ . '/functions.php';

function rights_manager_h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES);
}

// Coloured status label
function rights_manager_badge($status)
{
    $s = rights_manager_statuses()[$status] ?? array($status, '');
    return '<span class="rm-badge rm-' . rights_manager_h($status) . '" title="' . rights_manager_h($s[1]) . '">' . rights_manager_h($s[0]) . '</span>';
}

// Validity of a record: "valid", "until 2027-01-31", "expired 2025-01-31"
function rights_manager_validity_html($expires)
{
    $v    = rights_manager_validity(array((string) $expires), date('Y-m-d'), date('Y-m-d', strtotime('+' . rights_manager_days() . ' days')));
    $text = $expires === '' ? 'no end date' : ($v === 'expired' ? 'expired ' : 'until ') . $expires;
    return '<span class="rm-val rm-val-' . $v . '">' . rights_manager_h($text) . '</span>';
}

// A consent or licence with its validity. $extra = HTML
function rights_manager_chip(array $rec, $extra = '')
{
    return '<span class="rm-chip">' . ($rec['withdrawn'] !== '' ? '<b>withdrawn</b> ' : '') . rights_manager_h(($rec['kind'] === 'license' ? '© ' : '') . $rec['name']) . ' ' . rights_manager_validity_html($rec['expires']) . $extra . '</span>';
}

// Address of the preview image or '' (also when the user may not see the resource)
function rights_manager_thumb($ref)
{
    if (get_resource_access((int) $ref) === RESOURCE_ACCESS_CONFIDENTIAL || !is_file((string) get_resource_path($ref, true, 'thm', false, 'jpg'))) {
        return '';
    }
    return (string) get_resource_path($ref, false, 'thm', false, 'jpg');
}

// The face cut out of the preview by CSS, like the Faces plugin does it. $px = width and height
function rights_manager_face($face, $px = 64)
{
    $class = 'rm-face' . ($px > 64 ? ' rm-face-l' : ($px < 64 ? ' rm-face-' . (int) $px : ''));
    $empty = '<span class="' . $class . '"><small>No preview</small></span>';
    $box   = $face ? json_decode((string) $face['bbox'], true) : null;
    if (!is_array($box) || count($box) !== 4 || get_resource_access((int) $face['resource']) === RESOURCE_ACCESS_CONFIDENTIAL) {
        return $empty;
    }
    // the box belongs to the file in which faces_detect() looked for faces: screen size, else the original JPEG, else "pre"
    $ext = (string) (get_resource_data((int) $face['resource'])['file_extension'] ?? '');
    foreach (array(array('scr', 'jpg'), in_array(strtolower($ext), array('jpg', 'jpeg'), true) ? array('', $ext) : array('pre', 'jpg')) as $s) {
        $path = (string) get_resource_path((int) $face['resource'], true, $s[0], false, $s[1]);
        if (is_file($path) && is_readable($path)) {
            $size = getimagesize($path);
            $side = max($box[2] - $box[0], $box[3] - $box[1]) * 1.2;
            if (!$size || $side <= 0) {
                return $empty;
            }
            $k = $px / $side;
            return sprintf(
                '<span class="' . $class . '"><img loading="lazy" alt="" src="%s" style="width:%.0fpx;height:%.0fpx;left:%.0fpx;top:%.0fpx"></span>',
                rights_manager_h(get_resource_path((int) $face['resource'], false, $s[0], false, $s[1])),
                $size[0] * $k,
                $size[1] * $k,
                $px / 2 - ($box[0] + $box[2]) / 2 * $k,
                $px / 2 - ($box[1] + $box[3]) / 2 * $k
            );
        }
    }
    return $empty;
}

// status => number of resources
function rights_manager_counts()
{
    $out = array_fill_keys(array_keys(rights_manager_statuses()), 0);
    foreach (ps_query('SELECT status, COUNT(*) AS c FROM rights_manager_status GROUP BY status') as $r) {
        $out[$r['status']] = (int) $r['c'];
    }
    return $out;
}

// Resources and covered resources (cleared, expiring, not required) of every featured collection,
// sub-collections included: ref => [total, ok]
function rights_manager_coverage()
{
    $ok   = "SUM(CASE WHEN s.status IN ('cleared', 'expiring', 'not_required') THEN 1 ELSE 0 END)";
    $flat = array();
    foreach (ps_query("SELECT cr.collection, COUNT(*) AS c, $ok AS o FROM (SELECT DISTINCT collection, resource FROM collection_resource) cr
                         JOIN collection c ON c.ref = cr.collection AND c.type = ? JOIN rights_manager_status s ON s.resource = cr.resource GROUP BY cr.collection", array('i', COLLECTION_TYPE_FEATURED)) as $r) {
        $flat[(int) $r['collection']] = array((int) $r['c'], (int) $r['o']);
    }
    $out = array();
    foreach (rights_manager_tree() as $ref => $n) {
        $sub = array_values(array_intersect(rights_manager_subtree($ref), array_keys($flat)));
        if (count($sub) < 2) {
            $out[$ref] = $sub ? $flat[$sub[0]] : array(0, 0);
            continue;
        }
        // a resource can be in several sub-collections: count it once
        $r         = ps_query("SELECT COUNT(*) AS c, $ok AS o FROM rights_manager_status s WHERE s.resource IN (SELECT resource FROM collection_resource WHERE collection IN (" . ps_param_insert(count($sub)) . '))', ps_param_fill($sub, 'i'))[0];
        $out[$ref] = array((int) $r['c'], (int) $r['o']);
    }
    return $out;
}

// One page of resources: array(total, rows [resource, status, reasons, title])
function rights_manager_resources($status, $reason, $folder, $resource, $page, $per)
{
    $where  = array('1 = 1');
    $params = array();
    if (isset(rights_manager_statuses()[$status])) {
        $where[] = 's.status = ?';
        array_push($params, 's', $status);
    }
    if (isset(rights_manager_reasons()[$reason])) {
        $where[] = 'FIND_IN_SET(?, s.reasons) > 0';
        array_push($params, 's', $reason);
    }
    if ($resource > 0) {
        $where[] = 's.resource = ?';
        array_push($params, 'i', $resource);
    }
    if ($folder > 0 && ($sub = rights_manager_subtree($folder))) {
        $where[] = 's.resource IN (SELECT resource FROM collection_resource WHERE collection IN (' . ps_param_insert(count($sub)) . '))';
        $params  = array_merge($params, ps_param_fill($sub, 'i'));
    }
    $where = implode(' AND ', $where);
    $total = (int) ps_value("SELECT COUNT(*) AS `value` FROM rights_manager_status s WHERE $where", $params, 0);
    $rows  = ps_query(
        "SELECT s.resource, s.status, s.reasons, e.reason AS exempt_reason FROM rights_manager_status s LEFT JOIN rights_manager_exempt e ON e.resource = s.resource
          WHERE $where ORDER BY s.resource DESC LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per),
        $params
    );
    return array($total, $rows);
}
