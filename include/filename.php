<?php
// Rights Manager - rights information in the names of downloaded files (since 1.02).
//
// Template: text with placeholders (%until, %people ...). A part in [square brackets] is left out when
// one of its placeholders is empty, so files without rights information keep the name of ResourceSpace.
require_once __DIR__ . '/protect.php';

const RIGHTS_MANAGER_NAME_BYTES = 200; // without the extension; file systems allow 255 bytes

// placeholder => explanation. Longer names first where one begins like another (%licence_until, %licence)
function rights_manager_placeholders()
{
    return array(
        'name'          => 'Name ResourceSpace would use (without the extension)',
        'until'         => 'May be used until: the earliest end of licence and consents',
        'licence_until' => 'End of the licence',
        'consent_until' => 'End of the consent that ends first',
        'people'        => 'People in the picture: names from Faces and from consents linked by hand',
        'licence'       => 'Licence holder',
        'licence_id'    => 'Number of the licence',
        'licence_use'   => 'Use covered by the licence',
        'consent'       => 'Names of the consents, also consents for everyone, e.g. the event',
        'consent_id'    => 'Numbers of the consents',
        'consent_use'   => 'Use covered by all consents',
        'status'        => 'Rights status',
        'resource'      => 'Resource ID',
    );
}

// Licences, consents and people of resources:
// ref => [licenses => records, consents => records (with group = true: consent for everyone), people => [name, confirmed, withdrawn]]
function rights_manager_details(array $refs)
{
    $out = array_fill_keys($refs, array('licenses' => array(), 'consents' => array(), 'people' => array()));
    if (!$refs) {
        return $out;
    }
    $src    = rights_manager_sources();
    $in     = ps_param_insert(count($refs));
    $params = ps_param_fill($refs, 'i');
    $group  = array(); // consents for everyone
    $person = array(); // consents assigned to people
    foreach (rights_manager_rules() as $r) {
        if ($r['kind'] === 'consent' && $r['scope'] === 'folder') {
            $group[$r['record']] = true;
        } elseif ($r['kind'] === 'consent') {
            $person[$r['record']] = true;
        }
    }
    foreach (array('license' => 'licenses', 'consent' => 'consents') as $kind => $key) {
        if (!$src[$kind]) {
            continue;
        }
        list($table, $col) = rights_manager_link_table($kind);
        $records = rights_manager_records($kind);
        foreach (ps_query("SELECT DISTINCT resource, $col AS rec FROM $table WHERE resource IN ($in) ORDER BY $col", $params) as $r) {
            $rec = $records[(int) $r['rec']] ?? null;
            if ($rec && $rec['counts']) {
                $out[(int) $r['resource']][$key][] = $rec + array('group' => isset($group[$rec['ref']]), 'person' => isset($person[$rec['ref']]));
            }
        }
    }
    if ($src['faces']) {
        $gone = rights_manager_withdrawals('person');
        foreach (ps_query(
            "SELECT f.resource, f.node, n.name, MAX(c.node) AS confirmed FROM resource_face f JOIN node n ON n.ref = f.node
               LEFT JOIN rights_manager_confirm c ON c.resource = f.resource AND c.node = f.node AND c.box = UNHEX(MD5(f.bbox))
              WHERE f.node > 0 AND f.resource IN ($in) GROUP BY f.resource, f.node, n.name ORDER BY f.resource, MIN(f.ref)",
            $params
        ) as $r) {
            $out[(int) $r['resource']]['people'][] = array(
                'name' => rights_manager_tr($r['name']), 'confirmed' => $r['confirmed'] !== null, 'withdrawn' => isset($gone[(int) $r['node']]),
            );
        }
    }
    return $out;
}

// "Anna Kowalska" / "Kowalska, Anna" -> full: Anna Kowalska, first: Anna, initials: AK
function rights_manager_person_name($name, $style)
{
    $name  = trim((string) preg_replace('/\s+/u', ' ', $name));
    $comma = explode(',', $name, 2);
    if (count($comma) === 2 && trim($comma[1]) !== '') {
        $name = trim($comma[1]) . ' ' . trim($comma[0]);
    }
    if ($style === 'full') {
        return $name;
    }
    $words = array_values(array_filter(explode(' ', $name), 'strlen'));
    return $style === 'first' ? ($words[0] ?? '') : implode('', array_map(function ($w) { return mb_strtoupper(mb_substr($w, 0, 1)); }, $words));
}

// Values of the placeholders for one resource (without %name)
function rights_manager_name_values($ref, array $config, $external)
{
    $facts = rights_manager_facts(array($ref))[$ref] ?? null;
    if (!$facts) {
        return array('resource' => (string) $ref) + array_fill_keys(array_diff(array_keys(rights_manager_placeholders()), array('name')), '');
    }
    $details = rights_manager_details(array($ref))[$ref];
    $status  = rights_manager_calculate(array($ref))[$ref][0] ?? '';
    $date    = function ($d) use ($config) {
        return $d === null ? '' : ($d === '' ? $config['name_never'] : date($config['name_date'], strtotime($d)));
    };
    $list    = function (array $items) use ($config) {
        $items = array_values(array_unique(array_filter(array_map('trim', $items), 'strlen')));
        $more  = count($items) - $config['name_max'];
        return implode('+', array_slice($items, 0, $config['name_max'])) . ($more > 0 ? '+' . $more . ' more' : '');
    };
    $use     = function (array $records) use ($list) {
        return $list(array_merge(array(), ...array_map(function ($r) { return explode(',', $r['usage']); }, $records)));
    };
    // what all consents have in common; a consent without a stated use is not a limit
    $common  = null;
    foreach ($details['consents'] as $c) {
        $u = array_filter(array_map('trim', explode(',', $c['usage'])), 'strlen');
        if ($u) {
            $common = $common === null ? $u : array_intersect($common, $u);
        }
    }

    // names only for people who may see them in ResourceSpace
    $names = array();
    $field = (int) ($GLOBALS['faces_tag_field'] ?? 0);
    if (!$external || $config['name_external']) {
        if ($field > 0 && metadata_field_view_access($field) && !checkperm('faces-v')) {
            foreach ($details['people'] as $p) {
                if ($p['confirmed'] || !$config['name_confirmed']) {
                    $names[mb_strtolower($p['name'])] = $p['name'];
                }
            }
        }
        foreach ($details['consents'] as $c) {
            if (!$c['group'] && !$c['person']) { // linked by hand: the consent has the name of the person
                $names += array(mb_strtolower($c['holder']) => $c['holder']);
            }
        }
    }
    // names of consents are names of people, except consents for everyone
    $consents = array_filter($details['consents'], function ($c) use ($external, $config) { return $c['group'] || !$external || $config['name_external']; });
    list($licence_end, $consent_end, $end) = rights_manager_until($facts);
    return array(
        'until'         => $date($end),
        'licence_until' => $date($licence_end),
        'consent_until' => $date($consent_end),
        'people'        => $list(array_map(function ($n) use ($config) { return rights_manager_person_name($n, $config['name_people']); }, $names)),
        'licence'       => $list(array_column($details['licenses'], 'holder')),
        'licence_id'    => $list(array_map('strval', array_column($details['licenses'], 'ref'))),
        'licence_use'   => $use($details['licenses']),
        'consent'       => $list(array_column($consents, 'holder')),
        'consent_id'    => $list(array_map('strval', array_column($details['consents'], 'ref'))),
        'consent_use'   => $list($common ?? array()),
        'status'        => rights_manager_statuses()[$status][0] ?? '',
        'resource'      => (string) $ref,
    );
}

// Text that can be part of a file name on every system (and of the Content-Disposition header)
function rights_manager_name_clean($text, array $config)
{
    if ($config['name_ascii'] && function_exists('remove_accents')) {
        $text = remove_accents($text);
    }
    $text = trim((string) preg_replace(array('#[\\\\/:*?"<>|%;\x00-\x1f\x7f]+#', '/\s+/'), array('-', ' '), strip_tags($text)));
    return $config['name_space'] === '' ? $text : str_replace(' ', $config['name_space'], $text);
}

// Fills the template. $values: placeholder => clean text (no database access)
function rights_manager_name_render($template, array $values)
{
    $keys = array_keys($values);
    usort($keys, function ($a, $b) { return strlen($b) - strlen($a); });
    $pattern = '/%(' . implode('|', array_map('preg_quote', $keys)) . ')/';
    $fill    = function ($text) use ($pattern, $values) {
        return preg_replace_callback($pattern, function ($m) use ($values) { return $values[$m[1]]; }, $text);
    };
    $out = '';
    // split into [optional] and fixed parts first: a value with brackets must not be read as a part
    foreach (preg_split('/(\[[^\[\]]*\])/', $template, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
        if ($part !== '' && $part[0] === '[' && substr($part, -1) === ']') {
            $part = substr($part, 1, -1);
            preg_match_all($pattern, $part, $m);
            if (array_filter($m[1], function ($k) use ($values) { return $values[$k] === ''; })) {
                continue;
            }
        }
        $out .= $fill($part);
    }
    return $out;
}

// New name of the file (without the extension). $base = name by ResourceSpace without the extension
function rights_manager_name($ref, $base, array $config, $external)
{
    $values = array_map(function ($v) use ($config) { return rights_manager_name_clean($v, $config); }, rights_manager_name_values((int) $ref, $config, $external));
    $text   = rights_manager_name_clean_fixed($config['name_template']);
    $render = function ($name) use ($text, $values) { return trim(rights_manager_name_render($text, array('name' => $name) + $values), " .\t"); };
    $out    = $render($base);
    if (strlen($out) > RIGHTS_MANAGER_NAME_BYTES && strlen($base) > 30) {
        // too long: shorten the name by ResourceSpace in the middle - its end can tell alternative files apart
        $tail = mb_substr($base, -12);
        $room = RIGHTS_MANAGER_NAME_BYTES - strlen($render('x')) - strlen($tail);
        $out  = $render(mb_strcut($base, 0, max(12, $room), 'UTF-8') . '~' . $tail);
    }
    return mb_strcut($out, 0, RIGHTS_MANAGER_NAME_BYTES, 'UTF-8');
}

// Fixed text of the template: brackets and % have a meaning and stay
function rights_manager_name_clean_fixed($text)
{
    return (string) preg_replace('#[\\\\/:*?"<>|;\x00-\x1f\x7f]+#', '-', $text);
}

// Reads the settings of the page "File names" from a form or a preview request
function rights_manager_name_input(array $in)
{
    $text   = function ($k, $max) use ($in) { return mb_substr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), 0, $max); };
    $choice = function ($k, array $allowed) use ($in) { return in_array($in[$k] ?? null, $allowed, true) ? $in[$k] : $allowed[0]; };
    return array(
        'name_on'        => !empty($in['name_on']),
        'name_template'  => rights_manager_name_clean_fixed($text('name_template', 300)),
        'name_date'      => $choice('name_date', array_keys(rights_manager_date_formats())),
        'name_never'     => $text('name_never', 40),
        'name_people'    => $choice('name_people', array('full', 'first', 'initials')),
        'name_max'       => max(1, min(10, (int) $text('name_max', 3))),
        'name_confirmed' => !empty($in['name_confirmed']),
        'name_external'  => !empty($in['name_external']),
        'name_space'     => $choice('name_space', array('-', '_', '')),
        'name_ascii'     => !empty($in['name_ascii']),
    );
}

function rights_manager_date_formats()
{
    return array('Y-m-d' => '2027-01-31', 'Ymd' => '20270131', 'd.m.Y' => '31.01.2027', 'd-m-Y' => '31-01-2027', 'Y-m' => '2027-01');
}

// Hook in ResourceSpace's get_download_filename(): returns the complete new name or null (no change)
function rights_manager_download_name($ref, $size, $alternative, $ext)
{
    static $busy = false;
    $config = rights_manager_config();
    if ($busy || (int) $ref <= 0 || !$config['name_on'] || $config['name_template'] === '' || !rights_manager_ready()) {
        return null;
    }
    // the name without this plugin, including the changes of other plugins
    $busy = true;
    try {
        $base = get_download_filename((int) $ref, (string) $size, (int) $alternative, (string) $ext);
    } finally {
        $busy = false;
    }
    $dot  = strrpos($base, '.');
    $base = $dot === false ? array($base, (string) $ext) : array(substr($base, 0, $dot), substr($base, $dot + 1));
    rights_manager_memo_start();
    $name = rights_manager_name($ref, $base[0], $config, rights_manager_external());
    unset($GLOBALS['hook_return_value']); // $base already has the names of other plugins: do not append to them
    return $name !== '' ? $name . '.' . $base[1] : null;
}

// For the page "File names": array(before, after, external, values) or array(error)
function rights_manager_name_preview($ref, array $config)
{
    $data = $ref > 0 ? get_resource_data($ref) : false;
    if (!$data || get_resource_access($ref) === RESOURCE_ACCESS_CONFIDENTIAL) {
        return array('error' => 'There is no resource with this number.');
    }
    $saved = rights_manager_config();
    $GLOBALS['rights_manager_config'] = array('name_on' => false) + $saved; // the name without this plugin
    $before = get_download_filename($ref, '', -1, (string) $data['file_extension']);
    $GLOBALS['rights_manager_config'] = $saved;
    $dot    = strrpos($before, '.');
    $base   = $dot === false ? $before : substr($before, 0, $dot);
    $ext    = $dot === false ? '' : substr($before, $dot);
    $config = $config + $saved;
    return array(
        'before'   => $before,
        'after'    => rights_manager_name($ref, $base, $config, false) . $ext,
        'external' => rights_manager_name($ref, $base, $config, true) . $ext,
        'values'   => array('name' => $base) + array_map(function ($v) use ($config) { return rights_manager_name_clean($v, $config); }, rights_manager_name_values($ref, $config, false)),
    );
}

// A resource with licence or consent as an example
function rights_manager_name_sample()
{
    $src = rights_manager_sources();
    foreach (array('consent' => 'resource_consent', 'license' => 'resource_license') as $kind => $table) {
        $ref = $src[$kind] ? (int) ps_value("SELECT MAX(l.resource) AS `value` FROM $table l JOIN rights_manager_status s ON s.resource = l.resource", array(), 0) : 0;
        if ($ref > 0) {
            return $ref;
        }
    }
    return (int) ps_value('SELECT MAX(resource) AS `value` FROM rights_manager_status', array(), 0);
}
