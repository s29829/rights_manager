<?php
// Rights Manager - CSV reports and the summary sent by the cron (since 1.02)
require_once __DIR__ . '/faces.php';
require_once __DIR__ . '/filename.php';

// One CSV line. Spreadsheets run cells that begin with = + - @ as formulas: they get a leading apostrophe.
function rights_manager_csv($out, array $row, $sep)
{
    fputcsv($out, array_map(function ($v) {
        $v = (string) $v;
        return preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric($v) ? "'" . $v : $v;
    }, $row), $sep, '"', '');
}

// Resources with the filters of the page "Resources"
function rights_manager_csv_resources($out, $sep, $status, $reason, $folder)
{
    $until = function ($d) { return $d === null ? '' : ($d === '' ? 'no end date' : $d); };
    $title = 'field' . (int) ($GLOBALS['view_title_field'] ?? 8);
    $title = in_array(substr($title, 5), array_map('strval', get_resource_table_joins()), true) ? $title : "''";
    $names = function (array $records) { return implode('; ', array_map(function ($r) { return '#' . $r['ref'] . ' ' . $r['name']; }, $records)); };
    rights_manager_csv($out, array('Resource', 'Title', 'Status', 'Reasons', 'Use until', 'Licence until', 'Consent until', 'Licences', 'Consents', 'People', 'Unconfirmed people', 'No consent required', 'External shares', 'Address'), $sep);
    for ($page = 1; ; $page++) {
        $rows = array_column(rights_manager_resources($status, $reason, $folder, 0, $page, 500)[1], null, 'resource');
        if (!$rows) {
            return;
        }
        $refs    = rights_manager_ints(array_keys($rows));
        $in      = ps_param_insert(count($refs));
        $params  = ps_param_fill($refs, 'i');
        $now     = rights_manager_calculate($refs);
        $facts   = rights_manager_facts($refs);
        $details = rights_manager_details($refs);
        $titles  = array_column(ps_query("SELECT ref, $title AS title FROM resource WHERE ref IN ($in)", $params), 'title', 'ref');
        $shares  = array_column(ps_query("SELECT resource, COUNT(DISTINCT access_key) AS c FROM external_access_keys WHERE (expires IS NULL OR expires > NOW()) AND resource IN ($in) GROUP BY resource", $params), 'c', 'resource');
        foreach ($refs as $ref) {
            if (!isset($now[$ref])) {
                continue; // deleted meanwhile
            }
            list($licence, $consent, $both) = rights_manager_until($facts[$ref]);
            $people = $details[$ref]['people'];
            rights_manager_csv($out, array(
                $ref, rights_manager_tr($titles[$ref] ?? ''), rights_manager_statuses()[$now[$ref][0]][0],
                implode('; ', array_map(function ($c) { return rights_manager_reasons()[$c]; }, $now[$ref][1])),
                $until($both), $until($licence), $until($consent), $names($details[$ref]['licenses']), $names($details[$ref]['consents']),
                implode('; ', array_column($people, 'name')),
                implode('; ', array_column(array_filter($people, function ($p) { return !$p['confirmed']; }), 'name')),
                $rows[$ref]['exempt_reason'] ?? '', $shares[$ref] ?? 0, $GLOBALS['baseurl'] . '/?r=' . $ref,
            ), $sep);
        }
        flush();
    }
}

function rights_manager_csv_people($out, $sep)
{
    $has  = rights_manager_person_rules();
    $open = rights_manager_unconfirmed();
    $gone = rights_manager_withdrawals('person');
    rights_manager_csv($out, array('Person', 'Resources', 'Faces to confirm', 'Consents', 'Consent until', 'Withdrawn', 'Reason', 'Consents for single collections'), $sep);
    foreach (rights_manager_people() as $node => $p) {
        $all     = $has[$node][0] ?? array();
        $ends    = array_column($all, 'expires');
        $limited = array();
        foreach (array_diff_key($has[$node] ?? array(), array(0 => true)) as $folder => $recs) {
            foreach ($recs as $c) {
                $limited[] = rights_manager_folder_name($folder) . ': #' . $c['ref'] . ' ' . $c['name'] . ', ' . ($c['expires'] !== '' ? 'until ' . $c['expires'] : 'no end date');
            }
        }
        rights_manager_csv($out, array(
            $p['name'], $p['photos'], $open[$node] ?? 0,
            implode('; ', array_map(function ($c) { return '#' . $c['ref'] . ' ' . $c['name']; }, $all)),
            !$ends ? ($limited ? 'only in single collections' : 'no consent') : (in_array('', $ends, true) ? 'no end date' : max($ends)), $gone[$node]['date'] ?? '', $gone[$node]['reason'] ?? '', implode('; ', $limited),
        ), $sep);
    }
}

function rights_manager_csv_records($out, $sep)
{
    $gone = rights_manager_withdrawals('consent');
    rights_manager_csv($out, array('Type', 'Number', 'Name', 'Use', 'Valid until', 'Document', 'Resources', 'Withdrawn', 'Reason', 'Remark'), $sep);
    foreach (array('consent', 'license') as $kind) {
        foreach (rights_manager_records($kind) as $ref => $r) {
            rights_manager_csv($out, array(
                rights_manager_kind_label($kind), $ref, $r['name'], $r['usage'], $r['expires'] !== '' ? $r['expires'] : 'no end date', $r['file'] !== '' ? 'yes' : 'no',
                count(rights_manager_linked($kind, $ref)), $r['withdrawn'], $kind === 'consent' ? ($gone[$ref]['reason'] ?? '') : '', $r['counts'] ? '' : 'outbound - not counted',
            ), $sep);
        }
    }
}

// ---------------------------------------------------------------------------
// Summary for the people who look after rights
// ---------------------------------------------------------------------------

// Lines of the summary; array() = nothing to report. $before: numbers of the last summary
function rights_manager_digest_lines(array $now, array $before)
{
    $lines = array();
    foreach (array(
        'blocked' => 'Blocked resources', 'incomplete' => 'Incomplete resources', 'not_checked' => 'Resources not checked', 'expiring' => 'Resources with rights ending soon',
        'unconfirmed' => 'Face matches to confirm', 'unknown' => 'Unknown faces',
    ) as $k => $label) {
        if ($now[$k] > 0) {
            $diff    = isset($before[$k]) ? $now[$k] - (int) $before[$k] : 0;
            $lines[] = $label . ': ' . $now[$k] . ($diff !== 0 ? ' (' . ($diff > 0 ? '+' : '') . $diff . ' since the last summary)' : '');
        }
    }
    return $lines;
}

// Sends the summary if it is due. Called by the cron after the work is done.
function rights_manager_digest()
{
    $config = rights_manager_config();
    $days   = array('daily' => 1, 'weekly' => 7, 'monthly' => 30)[$config['notify']] ?? 0;
    $last   = json_decode(rights_manager_var('digest', '{}'), true);
    $last   = is_array($last) ? $last : array();
    if ($days === 0 || time() - (int) ($last['time'] ?? 0) < $days * 86400 - 3600) { // an hour less: the cron does not start at the same second
        return false;
    }
    $now   = rights_manager_counts() + array('unconfirmed' => array_sum(rights_manager_unconfirmed()), 'unknown' => rights_manager_unknown_count());
    $lines = rights_manager_digest_lines($now, (array) ($last['counts'] ?? array()));
    $soon  = date('Y-m-d', strtotime('+' . rights_manager_days() . ' days'));
    $from  = date('Y-m-d', strtotime('-' . $days . ' days'));
    $list  = array_filter(array_merge(rights_manager_records('consent'), rights_manager_records('license')), function ($r) use ($soon, $from) {
        return $r['counts'] && $r['withdrawn'] === '' && $r['expires'] !== '' && $r['expires'] <= $soon && $r['expires'] >= $from;
    });
    usort($list, function ($a, $b) { return strcmp($a['expires'], $b['expires']); });
    if ($list) {
        $lines[] = 'Consents and licences that ended or end soon: ' . count($list);
        foreach (array_slice($list, 0, 15) as $r) {
            $lines[] = '- ' . $r['expires'] . ' ' . rights_manager_kind_label($r['kind']) . ' #' . $r['ref'] . ' ' . $r['name'];
        }
    }
    $users = rights_manager_digest_users($config['notify_users']);
    if ($lines && $users) {
        $message = new ResourceSpaceUserNotification();
        $message->set_subject('Rights Manager: summary');
        $message->set_text('<b>Rights Manager: summary</b><br /><br />' . implode('<br />', array_map(function ($l) { return htmlspecialchars($l, ENT_QUOTES); }, $lines)));
        $message->url = $GLOBALS['baseurl'] . '/plugins/rights_manager/pages/setup.php';
        send_user_notification($users, $message);
    }
    set_sysvar('rights_manager_digest', json_encode(array('time' => time(), 'counts' => $now)));
    return $lines && $users;
}

// User names from the settings => user numbers; empty = all system administrators
function rights_manager_digest_users($names, &$unknown = array())
{
    $unknown = array();
    $names   = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $names)), 'strlen')));
    if (!$names) {
        return array_map('intval', array_column(get_notification_users('SYSTEM_ADMIN'), 'ref'));
    }
    $users = array();
    foreach ($names as $n) {
        $ref = (int) ps_value('SELECT ref AS `value` FROM user WHERE username = ? AND approved = 1', array('s', $n), 0);
        if ($ref > 0) {
            $users[] = $ref;
        } else {
            $unknown[] = $n;
        }
    }
    return array_values(array_unique($users));
}
