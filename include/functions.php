<?php
// Rights Manager - rules, links and rights status.
//
// Consents and licences stay in the tables of ResourceSpace's own plugins Consent Manager
// (consent, resource_consent) and License Manager (license, resource_license); people come from the
// Faces plugin (resource_face.node = option of the metadata field with the names).
// This plugin adds RULES: "this record applies to this featured collection / to this person / to this
// person in this featured collection".
//
//   rights_manager_rule    the rules (removed rules are kept, so that they can be restored);
//                          folder: rules of a person only - the collection they are limited to, 0 = everywhere
//   rights_manager_link    links in resource_consent / resource_license that were added by a rule;
//                          only these are removed again, links made by hand are never touched
//   rights_manager_status  calculated status of every resource (dirty = 1: calculate again)
//   rights_manager_exempt  resources marked by hand as "no consent required", with the reason
//   rights_manager_confirm    face matches confirmed by a person (resource, person, position of the face)
//   rights_manager_withdrawal withdrawn consents (kind consent) and people who withdrew (kind person)
//   rights_manager_log     who changed what
//
// The tables are created here and not from a dbstruct folder: ResourceSpace reads dbstruct only
// from plugins/, not for plugins in filestore/plugins.
//
// Work is done in small steps (rights_manager_work) by the options page and by the ResourceSpace cron.
// Rules point to a person (node), never to a face: the Faces plugin deletes and recreates the face
// records of a resource when its previews are created again.

const RIGHTS_MANAGER_CHUNK     = 200;
const RIGHTS_MANAGER_FULL_SECS = 72000; // the cron checks all resources again after 20 hours

// ---------------------------------------------------------------------------
// Tables, settings, sources
// ---------------------------------------------------------------------------

function rights_manager_tables()
{
    return array(
        'rights_manager_rule' => 'ref INT NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(10) NOT NULL, scope VARCHAR(10) NOT NULL,
            target INT NOT NULL, record INT NOT NULL, folder INT NOT NULL DEFAULT 0, removed TINYINT NOT NULL DEFAULT 0, pending TINYINT NOT NULL DEFAULT 1,
            created_by INT NULL, created DATETIME NULL, UNIQUE KEY rm_rule (kind, scope, target, record, folder)',
        'rights_manager_link' => 'kind VARCHAR(10) NOT NULL, record INT NOT NULL, resource INT NOT NULL,
            PRIMARY KEY (kind, record, resource), KEY rm_link_resource (resource)',
        'rights_manager_status' => "resource INT NOT NULL PRIMARY KEY, status VARCHAR(20) NOT NULL DEFAULT 'not_checked',
            reasons VARCHAR(255) NOT NULL DEFAULT '', dirty TINYINT NOT NULL DEFAULT 1,
            KEY rm_status (status), KEY rm_dirty (dirty)",
        'rights_manager_exempt' => 'resource INT NOT NULL PRIMARY KEY, reason VARCHAR(255) NOT NULL, created_by INT NULL, created DATETIME NULL',
        // box = UNHEX(MD5(resource_face.bbox)): the same face is found again when Faces creates its records
        // anew from the same picture; with another picture the confirmation no longer applies
        'rights_manager_confirm' => 'resource INT NOT NULL, node INT NOT NULL, box BINARY(16) NOT NULL, created_by INT NULL, created DATETIME NULL,
            PRIMARY KEY (resource, node, box)',
        // previous: end date of the consent before; person: withdrawn together with this person (0 = on its own)
        'rights_manager_withdrawal' => "kind VARCHAR(10) NOT NULL, target INT NOT NULL, reason VARCHAR(255) NOT NULL DEFAULT '', previous VARCHAR(10) NOT NULL DEFAULT '',
            person INT NOT NULL DEFAULT 0, created_by INT NULL, created DATETIME NOT NULL, PRIMARY KEY (kind, target)",
        'rights_manager_log' => 'ref INT NOT NULL AUTO_INCREMENT PRIMARY KEY, created DATETIME NOT NULL, user INT NULL, note TEXT NOT NULL',
    );
}

// Do all the tables exist? (asks the database: a failing query would show ResourceSpace's error page)
function rights_manager_tables_exist(array $names)
{
    static $known = array();
    $ask = array_values(array_filter($names, function ($n) use (&$known) { return !isset($known[$n]); }));
    if ($ask) {
        $found = ps_array(
            'SELECT table_name AS `value` FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (' . ps_param_insert(count($ask)) . ')',
            ps_param_fill($ask, 's')
        );
        if (count($found) < count($ask)) {
            return false;
        }
        foreach ($ask as $n) {
            $known[$n] = true;
        }
    }
    return true;
}

function rights_manager_ready()
{
    return (bool) ($GLOBALS['rights_manager_ready'] ?? ($GLOBALS['rights_manager_ready'] = rights_manager_tables_exist(array_keys(rights_manager_tables())) && rights_manager_has_folder()));
}

// The column rule.folder was added in 1.04
function rights_manager_has_folder()
{
    return (int) ps_value("SELECT COUNT(*) AS `value` FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rights_manager_rule' AND column_name = 'folder'", array(), 0) > 0;
}

// Creates missing tables (first use, new version, after "Reset plugin")
function rights_manager_install()
{
    if (rights_manager_ready()) {
        return;
    }
    foreach (rights_manager_tables() as $name => $columns) {
        ps_query('CREATE TABLE IF NOT EXISTS ' . $name . ' (' . $columns . ')');
    }
    if (!rights_manager_has_folder()) { // table from 1.00 - 1.03: existing rules of people apply everywhere
        ps_query('ALTER TABLE rights_manager_rule ADD COLUMN folder INT NOT NULL DEFAULT 0, DROP INDEX rm_rule, ADD UNIQUE KEY rm_rule (kind, scope, target, record, folder)');
    }
    $GLOBALS['rights_manager_ready'] = true;
    rights_manager_start_full();
}

// "Reset plugin": removes the plugin's own tables and settings. Consents, licences and their links
// to resources belong to ResourceSpace and stay.
function rights_manager_reset()
{
    foreach (array_keys(rights_manager_tables()) as $name) {
        ps_query('DROP TABLE IF EXISTS ' . $name);
    }
    foreach (array('days', 'cursor', 'checked', 'config', 'digest') as $k) {
        set_sysvar('rights_manager_' . $k, null);
    }
    $GLOBALS['rights_manager_ready'] = false;
    unset($GLOBALS['rights_manager_config']);
}

// Small values in ResourceSpace's sysvars table; always read from the database, because the options
// page and the cron can work at the same time
function rights_manager_var($name, $default = '')
{
    return (string) ps_value('SELECT `value` FROM sysvars WHERE name = ?', array('s', 'rights_manager_' . $name), $default);
}

// A consent or licence that ends within this number of days is "expiring"
function rights_manager_days()
{
    return max(1, min(365, (int) rights_manager_var('days', '30')));
}

// Settings of downloads, sharing, file names and the summary. Everything is off until it is switched on.
function rights_manager_config()
{
    if (!isset($GLOBALS['rights_manager_config'])) {
        $off      = array('blocked' => 'off', 'incomplete' => 'off', 'not_checked' => 'off', 'expiring' => 'off');
        $defaults = array(
            'download'       => $off,      // status => off, warn, block
            'share'          => $off,
            'free_groups'    => array(),   // user groups without these limits
            'name_on'        => false,
            'name_template'  => '%name[_until-%until][_%people][_%licence]',
            'name_date'      => 'Y-m-d',
            'name_never'     => '',        // text for "no end date"
            'name_people'    => 'full',    // full, first, initials
            'name_max'       => 3,         // names in one file name
            'name_confirmed' => false,     // only confirmed face matches
            'name_external'  => false,     // names of people also in external shares
            'name_space'     => '-',       // '' = keep spaces
            'name_ascii'     => true,
            'notify'         => 'off',     // off, daily, weekly, monthly
            'notify_users'   => '',
        );
        $saved = json_decode(rights_manager_var('config', '{}'), true);
        $saved = is_array($saved) ? array_intersect_key($saved, $defaults) : array();
        foreach (array('download', 'share') as $k) {
            $saved[$k] = array_merge($off, array_intersect_key((array) ($saved[$k] ?? array()), $off));
        }
        $GLOBALS['rights_manager_config'] = array_merge($defaults, $saved);
    }
    return $GLOBALS['rights_manager_config'];
}

function rights_manager_save_config(array $changes)
{
    $config = array_merge(rights_manager_config(), $changes);
    set_sysvar('rights_manager_config', json_encode($config, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    $GLOBALS['rights_manager_config'] = $config;
}

// Keeps lists in memory while files are downloaded (a collection can have thousands of resources).
// Not used where data is changed: rights_manager_memo_start() is only called by downloads and reports.
function rights_manager_memo_start()
{
    $GLOBALS['rights_manager_memo'] = $GLOBALS['rights_manager_memo'] ?? array();
}

function rights_manager_memo($key, callable $fn)
{
    if (!isset($GLOBALS['rights_manager_memo'])) {
        return $fn();
    }
    if (!isset($GLOBALS['rights_manager_memo'][$key])) {
        $GLOBALS['rights_manager_memo'][$key] = $fn();
    }
    return $GLOBALS['rights_manager_memo'][$key];
}

// Which ResourceSpace plugins can be used: array(consent => bool, license => bool, faces => bool)
function rights_manager_sources()
{
    static $out = null;
    if ($out === null) {
        $out = array(
            'consent' => is_plugin_activated('consentmanager') && rights_manager_tables_exist(array('consent', 'resource_consent')),
            'license' => is_plugin_activated('licensemanager') && rights_manager_tables_exist(array('license', 'resource_license')),
            'faces'   => is_plugin_activated('faces') && rights_manager_tables_exist(array('resource_face'))
                && (int) ps_value("SELECT COUNT(*) AS `value` FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'resource' AND column_name = 'faces_processed'", array(), 0) > 0,
        );
    }
    return $out;
}

function rights_manager_log($note)
{
    $user = (int) ($GLOBALS['userref'] ?? 0);
    ps_query('INSERT INTO rights_manager_log (created, user, note) VALUES (NOW(), ?, ?)', array('i', $user ?: null, 's', $note));
}

function rights_manager_tr($text)
{
    return (string) i18n_get_translated((string) $text);
}

// Runs $fn for slices of a list of numbers, until $end (microtime). Returns false when time ran out.
// The first slice is always done, so every call makes progress.
function rights_manager_chunks(array $refs, $end, callable $fn)
{
    foreach (array_chunk($refs, RIGHTS_MANAGER_CHUNK) as $i => $part) {
        if ($i > 0 && microtime(true) > $end) {
            return false;
        }
        $fn($part);
    }
    return true;
}

function rights_manager_ints(array $rows)
{
    return array_map('intval', $rows);
}

// ---------------------------------------------------------------------------
// Featured collections, people, records
// ---------------------------------------------------------------------------

// Featured collections in tree order: ref => [ref, name, parent, depth, path (refs of the parents)]
function rights_manager_tree()
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $nodes = array();
    foreach (ps_query('SELECT ref, name, parent FROM collection WHERE type = ?', array('i', COLLECTION_TYPE_FEATURED)) as $r) {
        $nodes[(int) $r['ref']] = array('ref' => (int) $r['ref'], 'name' => rights_manager_tr($r['name']), 'parent' => (int) $r['parent']);
    }
    $children = array();
    foreach ($nodes as $ref => $n) {
        $children[isset($nodes[$n['parent']]) ? $n['parent'] : 0][] = $ref;
    }
    $out  = array();
    $walk = function ($parent, array $path) use (&$walk, &$out, $nodes, $children) {
        $refs = $children[$parent] ?? array();
        usort($refs, function ($a, $b) use ($nodes) { return strnatcasecmp($nodes[$a]['name'], $nodes[$b]['name']); });
        foreach ($refs as $ref) {
            if (!isset($out[$ref])) { // protects against parent loops
                $out[$ref] = $nodes[$ref] + array('depth' => count($path), 'path' => $path);
                $walk($ref, array_merge($path, array($ref)));
            }
        }
    };
    $walk(0, array());
    return $out;
}

// The featured collection and everything below it
function rights_manager_subtree($ref)
{
    $out = array();
    foreach (rights_manager_tree() as $r => $n) {
        if ($r === (int) $ref || in_array((int) $ref, $n['path'], true)) {
            $out[] = $r;
        }
    }
    return $out;
}

// "Sessions / 2026 / Spring"
function rights_manager_folder_name($ref)
{
    $tree = rights_manager_tree();
    if (!isset($tree[$ref])) {
        return 'Deleted collection #' . (int) $ref;
    }
    return implode(' / ', array_map(function ($r) use ($tree) { return $tree[$r]['name']; }, array_merge($tree[$ref]['path'], array((int) $ref))));
}

// People recognised by the Faces plugin: node => [node, name, photos, faces, sample (face ref)]
function rights_manager_people()
{
    if (!rights_manager_sources()['faces']) {
        return array();
    }
    $out = array();
    foreach (ps_query(
        'SELECT f.node, n.name, COUNT(*) AS faces, COUNT(DISTINCT f.resource) AS photos, MAX(f.ref) AS sample
           FROM resource_face f JOIN resource r ON r.ref = f.resource LEFT JOIN node n ON n.ref = f.node
          WHERE f.node > 0 AND r.ref > 0 GROUP BY f.node, n.name'
    ) as $r) {
        $node       = (int) $r['node'];
        $out[$node] = array(
            'node'   => $node,
            'name'   => (string) $r['name'] !== '' ? rights_manager_tr($r['name']) : 'Deleted name #' . $node,
            'faces'  => (int) $r['faces'],
            'photos' => (int) $r['photos'],
            'sample' => (int) $r['sample'],
        );
    }
    uasort($out, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
    return $out;
}

// Consents or licences: ref => [kind, ref, name, holder, expires ('' = no end), usage, file, counts, withdrawn]
// counts = false: an outbound licence (rights given to others) does not cover own use
// withdrawn = date or ''. A withdrawn consent has ended, also when its date is changed in Consent Manager.
function rights_manager_records($kind)
{
    return rights_manager_memo('records_' . $kind, function () use ($kind) { return rights_manager_load_records($kind); });
}

function rights_manager_load_records($kind)
{
    $out = array();
    if (!in_array($kind, array('consent', 'license'), true) || !rights_manager_sources()[$kind]) {
        return $out;
    }
    $rows = $kind === 'consent'
        ? ps_query('SELECT ref, name, expires, consent_usage AS usage_text, file, 0 AS outbound FROM consent ORDER BY name, ref')
        : ps_query('SELECT ref, holder, description, expires, license_usage AS usage_text, file, outbound FROM license ORDER BY holder, ref');
    $gone = $kind === 'consent' ? rights_manager_withdrawals('consent') : array();
    foreach ($rows as $r) {
        $end  = $gone[(int) $r['ref']]['end'] ?? '';
        $name = $kind === 'consent' ? (string) $r['name'] : implode(' - ', array_filter(array(trim((string) $r['holder']), trim((string) $r['description'])), 'strlen'));
        $out[(int) $r['ref']] = array(
            'kind'    => $kind,
            'ref'     => (int) $r['ref'],
            'name'    => $name !== '' ? $name : '#' . (int) $r['ref'],
            'holder'  => trim((string) ($kind === 'consent' ? $r['name'] : $r['holder'])),
            'expires' => $end !== '' && ((string) $r['expires'] === '' || $r['expires'] > $end) ? $end : (string) $r['expires'],
            'usage'   => (string) $r['usage_text'],
            'file'    => (string) $r['file'],
            'counts'  => (int) $r['outbound'] !== 1,
            'withdrawn' => $gone[(int) $r['ref']]['date'] ?? '',
        );
    }
    return $out;
}

// Withdrawals: target => [reason, previous, person, date, end (last valid day = the day before)]
function rights_manager_withdrawals($kind)
{
    return rights_manager_memo('withdrawals_' . $kind, function () use ($kind) {
        $out = array();
        foreach (ps_query('SELECT target, reason, previous, person, created FROM rights_manager_withdrawal WHERE kind = ?', array('s', $kind)) as $r) {
            $date = substr((string) $r['created'], 0, 10);
            $out[(int) $r['target']] = array(
                'reason' => (string) $r['reason'], 'previous' => (string) $r['previous'], 'person' => (int) $r['person'],
                'date'   => $date, 'end' => date('Y-m-d', strtotime($date . ' -1 day')),
            );
        }
        return $out;
    });
}

function rights_manager_kind_label($kind)
{
    return $kind === 'license' ? 'Licence' : 'Consent';
}

// ---------------------------------------------------------------------------
// Rules
// ---------------------------------------------------------------------------

// All rules, newest first. removed: false = active only, true = all
function rights_manager_rules($removed = false)
{
    return rights_manager_memo('rules_' . (int) $removed, function () use ($removed) { return rights_manager_load_rules($removed); });
}

function rights_manager_load_rules($removed)
{
    $out = array();
    foreach (ps_query('SELECT ref, kind, scope, target, record, folder, removed, pending, created_by, created FROM rights_manager_rule' . ($removed ? '' : ' WHERE removed = 0') . ' ORDER BY ref DESC') as $r) {
        foreach (array('ref', 'target', 'record', 'folder', 'removed', 'pending', 'created_by') as $k) {
            $r[$k] = (int) $r[$k];
        }
        $out[$r['ref']] = $r;
    }
    return $out;
}

// Can the resources of the rule be determined now? If not (collection deleted, Faces plugin off),
// existing links are kept instead of being removed without anybody noticing.
function rights_manager_rule_resolvable(array $rule)
{
    $folder = $rule['scope'] === 'person' ? $rule['folder'] : $rule['target'];
    return ($rule['scope'] !== 'person' || rights_manager_sources()['faces']) && ($folder === 0 || isset(rights_manager_tree()[$folder]));
}

// Resources in the scope of a collection (with sub-collections) or a person. $folder: only the resources
// of the person in this collection, 0 = all
function rights_manager_scope($scope, $target, $folder = 0)
{
    if ($scope === 'person') {
        $refs = $folder > 0 ? rights_manager_subtree($folder) : array();
        return rights_manager_sources()['faces'] && ($folder <= 0 || $refs)
            ? rights_manager_ints(ps_array(
                'SELECT DISTINCT f.resource AS `value` FROM resource_face f JOIN resource r ON r.ref = f.resource WHERE f.node = ? AND r.ref > 0'
                    . ($refs ? ' AND f.resource IN (SELECT resource FROM collection_resource WHERE collection IN (' . ps_param_insert(count($refs)) . '))' : ''),
                array_merge(array('i', (int) $target), ps_param_fill($refs, 'i'))
            ))
            : array();
    }
    $refs = rights_manager_subtree($target);
    return $refs
        ? rights_manager_ints(ps_array(
            'SELECT DISTINCT cr.resource AS `value` FROM collection_resource cr JOIN resource r ON r.ref = cr.resource WHERE r.ref > 0 AND cr.collection IN (' . ps_param_insert(count($refs)) . ')',
            ps_param_fill($refs, 'i')
        ))
        : array();
}

// Featured collections of resources: resource => [collection, ...]
function rights_manager_memberships(array $resources)
{
    $tree = rights_manager_tree();
    $out  = array();
    foreach (array_chunk($resources, 1000) as $part) {
        foreach (ps_query('SELECT DISTINCT resource, collection FROM collection_resource WHERE resource IN (' . ps_param_insert(count($part)) . ')', ps_param_fill($part, 'i')) as $r) {
            if (isset($tree[(int) $r['collection']])) {
                $out[(int) $r['resource']][] = (int) $r['collection'];
            }
        }
    }
    return $out;
}

// The same person can agree to different things at different sessions, so the closest rule counts and
// replaces those above it: "Anna in Sessions / Spring" goes before "Anna in Sessions", and this one
// before "Anna everywhere" (0).
//   $own  collections with a rule of the person (as keys), 0 = everywhere
//   $in   collections the resource is in
// Returns the keys of $own that count. Several only when the resource is in separate collections.
function rights_manager_closest(array $own, array $in)
{
    $tree = rights_manager_tree();
    $hits = array();
    foreach ($in as $c) {
        foreach (isset($tree[$c]) ? array_merge($tree[$c]['path'], array($c)) : array() as $f) {
            if (isset($own[$f])) {
                $hits[$f] = true;
            }
        }
    }
    foreach (array_keys($hits) as $f) {
        foreach ($tree[$f]['path'] as $above) {
            unset($hits[$above]);
        }
    }
    return $hits ? array_keys($hits) : (isset($own[0]) ? array(0) : array());
}

// Consents of people from the active rules: node => collection (0 = everywhere) => [ref => record]
function rights_manager_person_rules()
{
    $consents = rights_manager_records('consent');
    $out      = array();
    foreach (rights_manager_rules() as $r) {
        if ($r['scope'] === 'person' && isset($consents[$r['record']])) {
            $out[$r['target']][$r['folder']][$r['record']] = $consents[$r['record']];
        }
    }
    return $out;
}

// function (resource, node): consents that count for this person in this resource, ref => record.
// Only for the resources given here.
function rights_manager_person_lookup(array $resources)
{
    $rules   = rights_manager_person_rules();
    $limited = array_filter($rules, function ($own) { return (bool) array_diff(array_keys($own), array(0)); });
    $in      = $limited ? rights_manager_memberships($resources) : array();
    return function ($resource, $node) use ($rules, $in) {
        $out = array();
        foreach (isset($rules[$node]) ? rights_manager_closest($rules[$node], $in[$resource] ?? array()) : array() as $f) {
            $out += $rules[$node][$f];
        }
        return $out;
    };
}

// What an assignment would do: [total, linked, faces, unknown, closer]
// closer: resources that keep another consent of the person, assigned to a collection further down
function rights_manager_preview($kind, $scope, array $targets, $record, array $folders = array(0))
{
    $all    = array();
    $closer = array();
    $rules  = $scope === 'person' ? rights_manager_person_rules() : array();
    foreach ($targets as $t) {
        if ($scope !== 'person') {
            $all += array_flip(rights_manager_scope($scope, $t));
            continue;
        }
        $refs = array();
        foreach ($folders as $f) {
            $refs += array_flip(rights_manager_scope($scope, $t, $f));
        }
        $new = array_flip($folders);
        $own = $new + ($rules[$t] ?? array());
        $in  = count($own) > 1 ? rights_manager_memberships(array_keys($refs)) : array();
        foreach (array_keys($refs) as $r) {
            if (count($own) === 1 || array_intersect_key($new, array_flip(rights_manager_closest($own, $in[$r] ?? array())))) {
                $all[$r] = true;
            } else {
                $closer[$r] = true;
            }
        }
    }
    $all    = array_keys($all);
    $linked = $record > 0 ? count(array_intersect($all, rights_manager_linked($kind, $record))) : 0;
    $out    = array('total' => count($all), 'linked' => $linked, 'faces' => 0, 'unknown' => 0, 'closer' => count($closer));
    if ($scope === 'folder' && $kind === 'consent' && rights_manager_sources()['faces']) {
        foreach (array_chunk($all, 1000) as $part) {
            $r = ps_query('SELECT COUNT(*) AS faces, SUM(CASE WHEN node > 0 THEN 0 ELSE 1 END) AS unknown_faces FROM resource_face WHERE resource IN (' . ps_param_insert(count($part)) . ')', ps_param_fill($part, 'i'))[0];
            $out['faces']   += (int) $r['faces'];
            $out['unknown'] += (int) $r['unknown_faces'];
        }
    }
    return $out;
}

// Adds rules (or restores removed ones). Returns the number of new rules; problems go to $error.
// $folders: collections to which the rules of people are limited, 0 = everywhere
function rights_manager_assign($kind, $scope, array $targets, $record, &$error, array $folders = array(0))
{
    $error   = '';
    $records = rights_manager_records($kind);
    if (!isset($records[$record])) {
        $error = 'Select a consent or licence.';
        return 0;
    }
    if (!$records[$record]['counts']) {
        $error = 'This licence is outbound (rights given to others). Only inbound licences cover the use of resources.';
        return 0;
    }
    if ($records[$record]['withdrawn'] !== '') {
        $error = 'This consent was withdrawn. Create a new consent.';
        return 0;
    }
    if (!in_array($scope, array('folder', 'person'), true) || ($scope === 'person' && $kind !== 'consent')) {
        $error = 'This assignment is not possible.';
        return 0;
    }
    $tree    = rights_manager_tree();
    $targets = array_values(array_unique(rights_manager_ints($targets)));
    if ($scope === 'folder') {
        $targets = array_values(array_filter($targets, function ($t) use ($tree) { return isset($tree[$t]); }));
        $folders = array(0);
    } else {
        $targets = rights_manager_known_people($targets);
        $folders = array_values(array_filter(array_unique(rights_manager_ints($folders)), function ($f) use ($tree) { return $f === 0 || isset($tree[$f]); }));
    }
    if (!$targets || !$folders) {
        $error = $scope === 'folder' || $targets ? 'Select a featured collection.' : 'Select at least one person.';
        return 0;
    }
    $n = 0;
    foreach ($targets as $t) {
        foreach ($folders as $f) {
            $key = array('s', $kind, 's', $scope, 'i', $t, 'i', $record, 'i', $f);
            $old = ps_query('SELECT ref, removed FROM rights_manager_rule WHERE kind = ? AND scope = ? AND target = ? AND record = ? AND folder = ?', $key);
            if ($old && !(int) $old[0]['removed']) {
                continue;
            }
            if ($old) {
                ps_query('UPDATE rights_manager_rule SET removed = 0, pending = 1 WHERE ref = ?', array('i', (int) $old[0]['ref']));
            } else {
                ps_query(
                    'INSERT INTO rights_manager_rule (kind, scope, target, record, folder, created_by, created) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                    array_merge($key, array('i', (int) ($GLOBALS['userref'] ?? 0)))
                );
            }
            rights_manager_log('Assigned: ' . rights_manager_rule_text(array('kind' => $kind, 'scope' => $scope, 'target' => $t, 'record' => $record, 'folder' => $f), $records));
            $n++;
        }
        if ($scope === 'person') {
            rights_manager_person_changed($t);
        }
    }
    return $n;
}

// People that exist, i.e. at least one face has the name
function rights_manager_known_people(array $nodes)
{
    $out = array();
    foreach (rights_manager_sources()['faces'] ? array_chunk(array_values($nodes), 1000) : array() as $part) {
        $out = array_merge($out, rights_manager_ints(ps_array('SELECT DISTINCT node AS `value` FROM resource_face WHERE node > 0 AND node IN (' . ps_param_insert(count($part)) . ')', ps_param_fill($part, 'i'))));
    }
    return $out;
}

// The rules of one person depend on each other (the closest one counts): check all of them again
function rights_manager_person_changed($node)
{
    ps_query("UPDATE rights_manager_rule SET pending = 1 WHERE scope = 'person' AND target = ?", array('i', (int) $node));
}

// Switches a rule off or on again. The links follow in rights_manager_work().
function rights_manager_rule_set($ref, $removed)
{
    $rule = rights_manager_rules(true)[(int) $ref] ?? null;
    if (!$rule || $rule['removed'] === ($removed ? 1 : 0)) {
        return false;
    }
    ps_query('UPDATE rights_manager_rule SET removed = ?, pending = 1 WHERE ref = ?', array('i', $removed ? 1 : 0, 'i', $rule['ref']));
    if ($rule['scope'] === 'person') {
        rights_manager_person_changed($rule['target']);
    }
    rights_manager_log(($removed ? 'Removed: ' : 'Restored: ') . rights_manager_rule_text($rule));
    return true;
}

// "Consent #14 Anna K. -> person Anna K."
function rights_manager_rule_text(array $rule, ?array $records = null)
{
    $records = $records ?? rights_manager_records($rule['kind']);
    return rights_manager_kind_label($rule['kind']) . ' #' . $rule['record'] . ' ' . ($records[$rule['record']]['name'] ?? '(deleted)')
        . ' -> ' . rights_manager_target_text($rule);
}

function rights_manager_target_text(array $rule)
{
    if ($rule['scope'] === 'person') {
        $name = (string) ps_value('SELECT name AS `value` FROM node WHERE ref = ?', array('i', $rule['target']), '');
        return 'person ' . ($name !== '' ? rights_manager_tr($name) : '#' . $rule['target']) . ($rule['folder'] > 0 ? ' in ' . rights_manager_folder_name($rule['folder']) : '');
    }
    return ($rule['kind'] === 'consent' ? 'everyone in ' : 'collection ') . rights_manager_folder_name($rule['target']);
}

// ---------------------------------------------------------------------------
// New records and validity dates
// ---------------------------------------------------------------------------

// '' (no end) or YYYY-MM-DD; null = invalid
function rights_manager_date($text)
{
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }
    $d = DateTime::createFromFormat('!Y-m-d', $text);
    return $d && $d->format('Y-m-d') === $text ? $text : null;
}

// Creates a consent or an inbound licence. $data: name, description, expires, usage (array). Returns the ref or 0.
function rights_manager_create_record($kind, array $data, &$error)
{
    $error   = '';
    $name    = mb_substr(trim((string) ($data['name'] ?? '')), 0, 200);
    $expires = rights_manager_date($data['expires'] ?? '');
    $usage   = implode(', ', array_intersect(rights_manager_usages($kind), (array) ($data['usage'] ?? array())));
    $desc    = trim((string) ($data['description'] ?? ''));
    if ($name === '') {
        $error = $kind === 'license' ? 'Enter the licence holder.' : 'Enter a name for the consent.';
    } elseif ($expires === null) {
        $error = 'The date "valid until" is not valid.';
    } elseif (!(rights_manager_sources()[$kind] ?? false)) {
        $error = 'The ResourceSpace plugin for this record is not active.';
    }
    if ($error !== '') {
        return 0;
    }
    $user = (int) ($GLOBALS['userref'] ?? 0);
    if ($kind === 'license') {
        // License Manager has no function for this; same columns as its own page. outbound 0 = rights we received
        ps_query(
            'INSERT INTO license (outbound, holder, license_usage, description, expires, created_by) VALUES (0, ?, ?, ?, ?, ?)',
            array('s', $name, 's', $usage, 's', $desc, 's', $expires ?: null, 'i', $user)
        );
        $ref = (int) sql_insert_id();
    } else {
        $ref = function_exists('consentmanager_create_consent')
            ? (int) consentmanager_create_consent($name, null, '', '', '', '', $usage, $desc, date('Y-m-d'), $expires ?: null, (string) $user)
            : 0;
    }
    if ($ref <= 0) {
        $error = 'ResourceSpace did not create the record (the permission "cm" or "t" is needed for consents).';
        return 0;
    }
    rights_manager_log('Created: ' . rights_manager_kind_label($kind) . ' #' . $ref . ' ' . $name . ($expires ? ', valid until ' . $expires : ', no end date'));
    return $ref;
}

// Stores the uploaded document (scan) where Consent Manager / License Manager expect it
function rights_manager_attach_file($kind, $ref, array $upload, &$error)
{
    $error = '';
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return true;
    }
    // e.g. larger than upload_max_filesize; process_file_upload() would stop the page here
    if ($upload['error'] !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        $error = 'The document was not received completely (too large?).';
        return false;
    }
    $plugin = $kind === 'license' ? 'licensemanager' : 'consentmanager';
    $fn     = $kind === 'license' ? 'get_license_file_path' : 'get_consent_file_path';
    if (!function_exists($fn)) {
        $inc = get_plugin_path($plugin) . '/include/file_functions.php';
        if (is_file($inc)) {
            include_once $inc;
        }
    }
    if (!function_exists($fn) || !function_exists('process_file_upload')) {
        $error = 'The document could not be stored (function missing in this ResourceSpace version).';
        return false;
    }
    $res = process_file_upload($upload, new SplFileInfo($fn((int) $ref)), array());
    if (empty($res['success'])) {
        $error = 'The document was not accepted by ResourceSpace (file type or size). Add it on the record\'s own page.';
        return false;
    }
    ps_query('UPDATE ' . ($kind === 'license' ? 'license' : 'consent') . ' SET file = ? WHERE ref = ?', array('s', mb_substr((string) $upload['name'], 0, 200), 'i', (int) $ref));
    return true;
}

// Kinds of use offered by Consent Manager / License Manager
function rights_manager_usages($kind)
{
    return array_values(array_map('strval', (array) ($GLOBALS[$kind === 'license' ? 'license_usage_mediums' : 'consent_usage_mediums'] ?? array())));
}

// New end date for several records ('' = no end)
function rights_manager_set_expiry($kind, array $refs, $expires)
{
    $records = rights_manager_records($kind);
    $n       = 0;
    foreach (array_unique(rights_manager_ints($refs)) as $ref) {
        if (!isset($records[$ref]) || $records[$ref]['withdrawn'] !== '' || $records[$ref]['expires'] === $expires) {
            continue;
        }
        ps_query('UPDATE ' . ($kind === 'license' ? 'license' : 'consent') . ' SET expires = ?, expiration_notice_sent = 0 WHERE ref = ?', array('s', $expires ?: null, 'i', $ref));
        rights_manager_mark_dirty(rights_manager_linked($kind, $ref));
        ps_query('UPDATE rights_manager_rule SET pending = 1 WHERE kind = ? AND record = ?', array('s', $kind, 'i', $ref));
        rights_manager_log('Validity: ' . rights_manager_kind_label($kind) . ' #' . $ref . ' ' . $records[$ref]['name'] . ', ' . ($records[$ref]['expires'] ?: 'no end date') . ' -> ' . ($expires ?: 'no end date'));
        $n++;
    }
    return $n;
}

// ---------------------------------------------------------------------------
// Withdrawn consents
// ---------------------------------------------------------------------------

// Kind consent: the consent ends (last valid day: yesterday).
// Kind person: every resource with a face of this person is blocked, also when a consent for everyone
// covers the collection; consents assigned to nobody else end as well.
// Returns the number of new withdrawals.
function rights_manager_withdraw($kind, array $targets, $reason, $person = 0)
{
    if (!in_array($kind, array('consent', 'person'), true)) {
        return 0;
    }
    $reason = mb_substr(trim((string) $reason), 0, 255);
    $known  = $kind === 'person' ? rights_manager_people() : rights_manager_records('consent');
    $done   = rights_manager_withdrawals($kind);
    $n      = 0;
    foreach (array_unique(rights_manager_ints($targets)) as $t) {
        if (!isset($known[$t]) || isset($done[$t])) {
            continue;
        }
        $previous = $kind === 'consent' ? (string) ps_value('SELECT expires AS `value` FROM consent WHERE ref = ?', array('i', $t), '') : '';
        ps_query(
            'INSERT IGNORE INTO rights_manager_withdrawal (kind, target, reason, previous, person, created_by, created) VALUES (?, ?, ?, ?, ?, ?, ?)',
            array('s', $kind, 'i', $t, 's', $reason, 's', $previous, 'i', (int) $person, 'i', (int) ($GLOBALS['userref'] ?? 0), 's', date('Y-m-d H:i:s'))
        );
        rights_manager_log('Withdrawn: ' . $kind . ' #' . $t . ' ' . $known[$t]['name'] . ($reason !== '' ? ' (' . $reason . ')' : ''));
        if ($kind === 'consent') {
            $end = date('Y-m-d', strtotime('-1 day'));
            if ($previous === '' || $previous > $end) {
                ps_query('UPDATE consent SET expires = ? WHERE ref = ?', array('s', $end, 'i', $t));
            }
        } else {
            rights_manager_withdraw('consent', rights_manager_own_consents($t), $reason, $t);
        }
        rights_manager_withdrawal_changed($kind, $t);
        $n++;
    }
    return $n;
}

// Takes a withdrawal back (entered by mistake, or the person agreed again)
function rights_manager_withdraw_undo($kind, $target)
{
    $w = rights_manager_withdrawals($kind)[(int) $target] ?? null;
    if (!$w) {
        return false;
    }
    ps_query('DELETE FROM rights_manager_withdrawal WHERE kind = ? AND target = ?', array('s', $kind, 'i', (int) $target));
    rights_manager_log('Withdrawal undone: ' . $kind . ' #' . (int) $target);
    if ($kind === 'consent') {
        ps_query('UPDATE consent SET expires = ? WHERE ref = ?', array('s', $w['previous'] ?: null, 'i', (int) $target));
    } else {
        foreach (rights_manager_withdrawals('consent') as $ref => $c) {
            if ($c['person'] === (int) $target) {
                rights_manager_withdraw_undo('consent', $ref);
            }
        }
    }
    rights_manager_withdrawal_changed($kind, (int) $target);
    return true;
}

// Consents that the rules assign to this person and to nothing else
function rights_manager_own_consents($node)
{
    $own   = array();
    $other = array();
    foreach (rights_manager_rules() as $r) {
        if ($r['kind'] === 'consent') {
            if ($r['scope'] === 'person' && $r['target'] === (int) $node) {
                $own[$r['record']] = true;
            } else {
                $other[$r['record']] = true;
            }
        }
    }
    return array_keys(array_diff_key($own, $other));
}

function rights_manager_withdrawal_changed($kind, $target)
{
    rights_manager_mark_dirty($kind === 'person' ? rights_manager_scope('person', $target) : rights_manager_linked('consent', $target));
    if ($kind === 'consent') {
        ps_query("UPDATE rights_manager_rule SET pending = 1 WHERE kind = 'consent' AND record = ?", array('i', (int) $target));
    }
}

// ---------------------------------------------------------------------------
// Links: resource_consent / resource_license follow the rules
// ---------------------------------------------------------------------------

function rights_manager_link_table($kind)
{
    return $kind === 'license' ? array('resource_license', 'license') : array('resource_consent', 'consent');
}

function rights_manager_linked($kind, $record)
{
    if (!rights_manager_sources()[$kind]) {
        return array();
    }
    list($table, $col) = rights_manager_link_table($kind);
    return rights_manager_ints(ps_array("SELECT DISTINCT resource AS `value` FROM $table WHERE $col = ?", array('i', (int) $record)));
}

function rights_manager_add_links($kind, $record, array $resources)
{
    if (!$resources) {
        return;
    }
    list($table, $col) = rights_manager_link_table($kind);
    $own    = array();
    $native = array();
    foreach ($resources as $r) {
        array_push($own, 's', $kind, 'i', $record, 'i', $r);
        array_push($native, 'i', $r, 'i', $record);
    }
    // own table first: after an interruption the link is completed, never left behind as "made by hand"
    ps_query('INSERT IGNORE INTO rights_manager_link (kind, record, resource) VALUES ' . implode(',', array_fill(0, count($resources), '(?, ?, ?)')), $own);
    ps_query("INSERT INTO $table (resource, $col) VALUES " . implode(',', array_fill(0, count($resources), '(?, ?)')), $native);
    foreach ($resources as $r) {
        resource_log($r, '', '', 'Rights Manager: linked ' . strtolower(rights_manager_kind_label($kind)) . ' ' . $record);
    }
}

function rights_manager_remove_links($kind, $record, array $resources)
{
    if (!$resources) {
        return;
    }
    list($table, $col) = rights_manager_link_table($kind);
    $in = ps_param_insert(count($resources));
    ps_query("DELETE FROM $table WHERE $col = ? AND resource IN ($in)", array_merge(array('i', $record), ps_param_fill($resources, 'i')));
    ps_query("DELETE FROM rights_manager_link WHERE kind = ? AND record = ? AND resource IN ($in)", array_merge(array('s', $kind, 'i', $record), ps_param_fill($resources, 'i')));
    foreach ($resources as $r) {
        resource_log($r, '', '', 'Rights Manager: unlinked ' . strtolower(rights_manager_kind_label($kind)) . ' ' . $record);
    }
}

// Brings the links of one record in line with its rules. Returns false when time ran out.
function rights_manager_sync_record($kind, $record, $end)
{
    if (!rights_manager_sources()[$kind] || !isset(rights_manager_records($kind)[$record])) {
        return true; // plugin off or record deleted: nothing to link
    }
    $wanted   = array();
    $affected = array();
    $complete = true;
    foreach (rights_manager_rules(true) as $rule) {
        if ($rule['kind'] !== $kind || $rule['record'] !== $record) {
            continue;
        }
        $refs      = array_flip(rights_manager_scope($rule['scope'], $rule['target'], $rule['folder']));
        $affected += $refs;
        if (!$rule['removed']) {
            if ($rule['scope'] === 'person') { // not where another consent of the person is closer
                $applies = rights_manager_person_lookup(array_keys($refs));
                $refs    = array_filter($refs, function ($ref) use ($applies, $rule) { return isset($applies($ref, $rule['target'])[$rule['record']]); }, ARRAY_FILTER_USE_KEY);
            }
            $wanted  += $refs;
            $complete = $complete && rights_manager_rule_resolvable($rule);
        }
    }
    $own    = array_flip(rights_manager_ints(ps_array('SELECT resource AS `value` FROM rights_manager_link WHERE kind = ? AND record = ?', array('s', $kind, 'i', $record))));
    $linked = array_flip(rights_manager_linked($kind, $record));
    rights_manager_mark_dirty(array_keys($affected + $own));

    $ok = rights_manager_chunks(array_keys(array_diff_key($wanted, $linked)), $end, function ($part) use ($kind, $record) {
        rights_manager_add_links($kind, $record, $part);
    });
    if ($ok && $complete) {
        $ok = rights_manager_chunks(array_keys(array_diff_key($own, $wanted)), $end, function ($part) use ($kind, $record) {
            rights_manager_remove_links($kind, $record, $part);
        });
    }
    return $ok;
}

// The same for single resources (added to / removed from a collection just now)
function rights_manager_sync_resources(array $resources)
{
    $resources = array_values(array_unique(rights_manager_ints($resources)));
    if (!$resources) {
        return;
    }
    $in      = ps_param_insert(count($resources));
    $params  = ps_param_fill($resources, 'i');
    $exists  = rights_manager_ints(ps_array("SELECT ref AS `value` FROM resource WHERE ref > 0 AND ref IN ($in)", $params));
    $member  = array(); // collection => resources
    foreach (ps_query("SELECT collection, resource FROM collection_resource WHERE resource IN ($in)", $params) as $r) {
        $member[(int) $r['collection']][] = (int) $r['resource'];
    }
    $wanted = array(); // kind => record => [resource => true]
    $keep   = array(); // records with a rule that is not decided here
    foreach (rights_manager_rules() as $rule) {
        if (!rights_manager_rule_resolvable($rule)) {
            $keep[$rule['kind']][$rule['record']] = true;
            continue;
        }
        if ($rule['scope'] === 'person') {
            continue; // below
        }
        foreach (rights_manager_subtree($rule['target']) as $c) {
            foreach (array_intersect($member[$c] ?? array(), $exists) as $r) {
                $wanted[$rule['kind']][$rule['record']][$r] = true;
            }
        }
    }
    if ($exists && rights_manager_sources()['faces'] && rights_manager_sources()['consent']) {
        $applies = rights_manager_person_lookup($exists);
        foreach (ps_query("SELECT DISTINCT resource, node FROM resource_face WHERE node > 0 AND resource IN ($in)", $params) as $f) {
            foreach (in_array((int) $f['resource'], $exists, true) ? $applies((int) $f['resource'], (int) $f['node']) : array() as $record => $rec) {
                $wanted['consent'][$record][(int) $f['resource']] = true;
            }
        }
    }
    foreach ($wanted as $kind => $records) {
        $known = rights_manager_records($kind);
        list($table, $col) = rights_manager_link_table($kind);
        foreach (array_intersect_key($records, $known) as $record => $refs) {
            $have = rights_manager_ints(ps_array("SELECT resource AS `value` FROM $table WHERE $col = ? AND resource IN ($in)", array_merge(array('i', $record), $params)));
            rights_manager_add_links($kind, $record, array_values(array_diff(array_keys($refs), $have)));
        }
    }
    $stale = array();
    foreach (ps_query("SELECT kind, record, resource FROM rights_manager_link WHERE resource IN ($in)", $params) as $l) {
        if (rights_manager_sources()[$l['kind']] && !isset($wanted[$l['kind']][(int) $l['record']][(int) $l['resource']]) && !isset($keep[$l['kind']][(int) $l['record']])) {
            $stale[$l['kind']][(int) $l['record']][] = (int) $l['resource'];
        }
    }
    foreach ($stale as $kind => $records) {
        foreach ($records as $record => $refs) {
            rights_manager_remove_links($kind, $record, $refs);
        }
    }
    rights_manager_update_status($resources);
}

// ---------------------------------------------------------------------------
// Status
// ---------------------------------------------------------------------------

function rights_manager_statuses()
{
    return array(
        'blocked'      => array('Blocked', 'A consent or licence has expired or was withdrawn'),
        'incomplete'   => array('Incomplete', 'A licence or a consent is missing, or a match is not confirmed'),
        'not_checked'  => array('Not checked', 'The Faces plugin has not processed the resource'),
        'expiring'     => array('Expiring', 'Valid now, but a consent or licence ends soon'),
        'not_required' => array('Not required', 'Marked by hand: no consent required. The licence is valid'),
        'cleared'      => array('Cleared', 'The licence is valid and every detected face has a valid consent'),
    );
}

function rights_manager_reasons()
{
    return array(
        'withdrawn'        => 'Consent withdrawn',
        'license_expired'  => 'Licence expired',
        'consent_expired'  => 'Consent expired',
        'no_license'       => 'No licence',
        'unknown_face'     => 'Unknown face',
        'no_consent'       => 'Person without consent',
        'unconfirmed'      => 'Face match not confirmed',
        'not_scanned'      => 'Not processed by Faces',
        'license_expiring' => 'Licence ends soon',
        'consent_expiring' => 'Consent ends soon',
        'exempt'           => 'Marked: no consent required',
    );
}

// Best validity of several end dates ('' = no end): none, expired, expiring, valid
function rights_manager_validity(array $ends, $today, $soon)
{
    $best = 'none';
    foreach ($ends as $e) {
        if ($e === '' || $e > $soon) {
            return 'valid';
        }
        if ($e >= $today) {
            $best = 'expiring';
        } elseif ($best === 'none') {
            $best = 'expired';
        }
    }
    return $best;
}

// Status of one resource from its facts (no database access):
//   licenses  end dates of the linked inbound licences
//   group     end dates of consents for everyone in a collection the resource is in
//   people    node => end dates of the person's consents that count for this resource
//   manual    consents linked by hand, one list of end dates per person: an expired consent counts
//             unless the same person also has a valid one
//   faces     detected faces: array(node (0 = unknown), match confirmed by a person)
//   withdrawn people in the picture who withdrew their consent: node => last valid day
//   ended     true: a consent linked to the resource was withdrawn
//   scanned   true / false; null = Faces plugin not in use
//   exempt    marked by hand: no consent required
// Returns array(status, reasons).
function rights_manager_evaluate(array $f, $today, $soon)
{
    $why = array();
    $lic = rights_manager_validity($f['licenses'], $today, $soon);
    if ($lic !== 'valid') {
        $why[$lic === 'none' ? 'no_license' : 'license_' . $lic] = true;
    }
    if ($f['exempt']) {
        $why['exempt'] = true;
    } else {
        $group   = rights_manager_validity($f['group'], $today, $soon);
        $covered = $group === 'valid' || $group === 'expiring';
        if ($f['scanned'] === false) {
            $why['not_scanned'] = true;
        }
        // Nobody knows who is in the picture: the collection's consent itself must be valid
        if ($f['scanned'] !== true && ($group === 'expired' || $group === 'expiring')) {
            $why['consent_' . $group] = true;
        }
        foreach ($f['faces'] as list($node, $confirmed)) {
            if ($node > 0 && isset($f['withdrawn'][$node])) {
                $why['withdrawn'] = true;
                continue;
            }
            if ($covered) {
                if ($group === 'expiring') {
                    $why['consent_expiring'] = true;
                }
                continue;
            }
            $own = $node > 0 ? rights_manager_validity($f['people'][$node] ?? array(), $today, $soon) : 'none';
            if ($own === 'valid' || $own === 'expiring') {
                // ResourceSpace does not store whether a person or the software named the face, so a
                // match alone never clears a resource: it has to be confirmed
                if (!$confirmed) {
                    $why['unconfirmed'] = true;
                }
                if ($own === 'expiring') {
                    $why['consent_expiring'] = true;
                }
            } elseif ($own === 'expired' || $group === 'expired') {
                $why['consent_expired'] = true;
            } else {
                $why[$node > 0 ? 'no_consent' : 'unknown_face'] = true;
            }
        }
        foreach ($covered ? array() : $f['manual'] as $ends) {
            $manual = rights_manager_validity($ends, $today, $soon);
            if ($manual === 'expired' || $manual === 'expiring') {
                $why['consent_' . $manual] = true;
            }
        }
        if (isset($why['consent_expired']) && $f['ended']) {
            $why['withdrawn'] = true;
        }
    }
    $any = function (...$codes) use ($why) { return (bool) array_intersect_key($why, array_flip($codes)); };
    if ($any('license_expired', 'consent_expired', 'withdrawn')) {
        $status = 'blocked';
    } elseif ($any('no_license', 'unknown_face', 'no_consent', 'unconfirmed')) {
        $status = 'incomplete';
    } elseif ($any('not_scanned')) {
        $status = 'not_checked';
    } elseif ($any('license_expiring', 'consent_expiring')) {
        $status = 'expiring';
    } else {
        $status = $f['exempt'] ? 'not_required' : 'cleared';
    }
    return array($status, array_values(array_intersect(array_keys(rights_manager_reasons()), array_keys($why))));
}

// Until when may the resource be used? array(licence, consent, both): null = nothing recorded,
// '' = no end date, otherwise the last valid day. The longest licence counts; with consents the person
// whose consent ends first.
function rights_manager_until(array $f)
{
    $longest  = function (array $ends) { return !$ends ? null : (in_array('', $ends, true) ? '' : max($ends)); };
    $earliest = function (array $ends) {
        $known = array_filter($ends, function ($e) { return $e !== null; });
        $dates = array_filter($known, 'strlen');
        return $dates ? min($dates) : ($known ? '' : null);
    };
    $parts = array();
    if (!$f['exempt']) {
        foreach ($f['faces'] as $face) {
            $parts[] = $f['withdrawn'][$face[0]] ?? $longest(array_merge($f['people'][$face[0]] ?? array(), $f['group']));
        }
        foreach ($f['manual'] as $ends) {
            $parts[] = $longest(array_merge($ends, $f['group']));
        }
        if (!$parts) {
            $parts[] = $longest($f['group']);
        }
    }
    $licence = $longest($f['licenses']);
    $consent = $earliest($parts);
    return array($licence, $consent, $earliest(array($licence, $consent)));
}

// Facts for rights_manager_evaluate() of up to some hundred resources: ref => facts.
// Deleted resources (and templates) are left out.
function rights_manager_facts(array $refs)
{
    $refs = array_values(array_unique(rights_manager_ints($refs)));
    if (!$refs) {
        return array();
    }
    $src    = rights_manager_sources();
    $in     = ps_param_insert(count($refs));
    $params = ps_param_fill($refs, 'i');
    $out    = array();
    foreach (ps_query(
        'SELECT ref' . ($src['faces'] ? ', faces_processed' : '') . " FROM resource WHERE ref > 0 AND archive <> ? AND ref IN ($in)",
        array_merge(array('i', (int) ($GLOBALS['resource_deletion_state'] ?? 3)), $params)
    ) as $r) {
        $out[(int) $r['ref']] = array(
            'licenses' => array(), 'group' => array(), 'people' => array(), 'manual' => array(), 'faces' => array(), 'withdrawn' => array(), 'ended' => false,
            'scanned'  => $src['faces'] ? (int) $r['faces_processed'] === 1 : null, 'exempt' => false,
        );
    }
    if ($src['license']) {
        foreach (ps_query("SELECT rl.resource, l.expires FROM resource_license rl JOIN license l ON l.ref = rl.license WHERE (l.outbound IS NULL OR l.outbound <> 1) AND rl.resource IN ($in)", $params) as $r) {
            if (isset($out[(int) $r['resource']])) {
                $out[(int) $r['resource']]['licenses'][] = (string) $r['expires'];
            }
        }
    }
    if ($src['faces']) {
        $gone = rights_manager_withdrawals('person');
        foreach (ps_query(
            "SELECT f.resource, f.node, c.resource AS confirmed FROM resource_face f
               LEFT JOIN rights_manager_confirm c ON c.resource = f.resource AND c.node = f.node AND c.box = UNHEX(MD5(f.bbox)) WHERE f.resource IN ($in)",
            $params
        ) as $r) {
            $ref  = (int) $r['resource'];
            $node = (int) $r['node'];
            if (isset($out[$ref])) {
                $out[$ref]['faces'][] = array($node, $r['confirmed'] !== null);
                if (isset($gone[$node])) {
                    $out[$ref]['withdrawn'][$node] = $gone[$node]['end'];
                }
            }
        }
    }
    if ($src['consent']) {
        $consents = rights_manager_records('consent');
        $applies  = rights_manager_person_lookup($refs);
        $folders  = array(); // collection => [consent ref => end date]
        $person   = array(); // consent ref => node
        foreach (rights_manager_rules() as $rule) {
            if ($rule['kind'] !== 'consent' || !isset($consents[$rule['record']])) {
                continue;
            }
            if ($rule['scope'] === 'person') {
                $person[$rule['record']] = $rule['target'];
            } else {
                foreach (rights_manager_subtree($rule['target']) as $c) {
                    $folders[$c][$rule['record']] = $consents[$rule['record']]['expires'];
                }
            }
        }
        if ($folders) {
            foreach (ps_query("SELECT resource, collection FROM collection_resource WHERE resource IN ($in)", $params) as $r) {
                if (isset($out[(int) $r['resource']], $folders[(int) $r['collection']])) {
                    $out[(int) $r['resource']]['group'] = array_merge($out[(int) $r['resource']]['group'], array_values($folders[(int) $r['collection']]));
                }
            }
        }
        foreach ($out as $ref => $f) {
            foreach (array_unique(array_column($f['faces'], 0)) as $node) {
                if ($ends = array_column($applies($ref, $node), 'expires')) {
                    $out[$ref]['people'][$node] = $ends;
                }
            }
        }
        foreach (ps_query(
            "SELECT rc.resource, rc.consent FROM resource_consent rc LEFT JOIN rights_manager_link l ON l.kind = 'consent' AND l.record = rc.consent AND l.resource = rc.resource
              WHERE l.resource IS NULL AND rc.resource IN ($in)",
            $params
        ) as $r) {
            $c = (int) $r['consent'];
            if (!isset($out[(int) $r['resource']], $consents[$c])) {
                continue;
            }
            $manual = &$out[(int) $r['resource']]['manual'];
            if (isset($person[$c])) {
                $manual['node' . $person[$c]]   = $manual['node' . $person[$c]] ?? array_column($applies((int) $r['resource'], $person[$c]), 'expires');
                $manual['node' . $person[$c]][] = $consents[$c]['expires'];
            } else {
                $manual['name' . mb_strtolower(trim($consents[$c]['name']))][] = $consents[$c]['expires'];
            }
            unset($manual);
        }
        $ended = array_keys(rights_manager_withdrawals('consent'));
        if ($ended) {
            foreach (ps_array("SELECT DISTINCT resource AS `value` FROM resource_consent WHERE resource IN ($in) AND consent IN (" . ps_param_insert(count($ended)) . ')', array_merge($params, ps_param_fill($ended, 'i'))) as $r) {
                if (isset($out[(int) $r])) {
                    $out[(int) $r]['ended'] = true;
                }
            }
        }
    }
    foreach (ps_array("SELECT resource AS `value` FROM rights_manager_exempt WHERE resource IN ($in)", $params) as $r) {
        if (isset($out[(int) $r])) {
            $out[(int) $r]['exempt'] = true;
        }
    }
    return $out;
}

// Status now: ref => array(status, reasons)
function rights_manager_calculate(array $refs)
{
    $today = date('Y-m-d');
    $soon  = date('Y-m-d', strtotime('+' . rights_manager_days() . ' days'));
    return array_map(function ($f) use ($today, $soon) { return rights_manager_evaluate($f, $today, $soon); }, rights_manager_facts($refs));
}

function rights_manager_update_status(array $refs)
{
    $refs = array_values(array_unique(rights_manager_ints($refs)));
    if (!$refs) {
        return;
    }
    $now    = rights_manager_calculate($refs);
    $params = array();
    foreach ($now as $ref => $s) {
        array_push($params, 'i', $ref, 's', $s[0], 's', implode(',', $s[1]));
    }
    if ($now) {
        ps_query('REPLACE INTO rights_manager_status (resource, status, reasons, dirty) VALUES ' . implode(',', array_fill(0, count($now), '(?, ?, ?, 0)')), $params);
    }
    $gone = array_values(array_diff($refs, array_keys($now)));
    if ($gone) {
        ps_query('DELETE FROM rights_manager_status WHERE resource IN (' . ps_param_insert(count($gone)) . ')', ps_param_fill($gone, 'i'));
    }
}

function rights_manager_mark_dirty(array $refs)
{
    foreach (array_chunk($refs, 1000) as $part) {
        ps_query('INSERT INTO rights_manager_status (resource) VALUES ' . implode(',', array_fill(0, count($part), '(?)')) . ' ON DUPLICATE KEY UPDATE dirty = 1', ps_param_fill($part, 'i'));
    }
}

// Marks resources "no consent required" ($reason) or takes the mark away ($reason = '')
function rights_manager_set_exempt(array $refs, $reason)
{
    $refs   = array_keys(rights_manager_facts(array_slice($refs, 0, 500)));
    $reason = mb_substr(trim((string) $reason), 0, 255);
    if (!$refs) {
        return 0;
    }
    foreach ($refs as $r) {
        if ($reason === '') {
            ps_query('DELETE FROM rights_manager_exempt WHERE resource = ?', array('i', $r));
        } else {
            ps_query('REPLACE INTO rights_manager_exempt (resource, reason, created_by, created) VALUES (?, ?, ?, NOW())', array('i', $r, 's', $reason, 'i', (int) ($GLOBALS['userref'] ?? 0)));
        }
        resource_log($r, '', '', 'Rights Manager: ' . ($reason === '' ? 'consent required again' : 'no consent required - ' . $reason));
    }
    rights_manager_update_status($refs);
    rights_manager_log(($reason === '' ? 'Consent required again' : 'No consent required (' . $reason . ')') . ': resources ' . implode(', ', $refs));
    return count($refs);
}

// ---------------------------------------------------------------------------
// Work in steps
// ---------------------------------------------------------------------------

// Starts a check of all rules and all resources
function rights_manager_start_full()
{
    ps_query('UPDATE rights_manager_rule SET pending = 1 WHERE removed = 0');
    set_sysvar('rights_manager_cursor', '1');
}

function rights_manager_full_due()
{
    return time() - (int) rights_manager_var('checked', '0') > RIGHTS_MANAGER_FULL_SECS && (int) rights_manager_var('cursor', '0') === 0;
}

// What is left: [rules, resources]
function rights_manager_left()
{
    $cursor = (int) rights_manager_var('cursor', '0');
    return array(
        'rules'     => (int) ps_value('SELECT COUNT(*) AS `value` FROM rights_manager_rule WHERE pending > 0', array(), 0),
        'resources' => $cursor > 0
            ? (int) ps_value('SELECT COUNT(*) AS `value` FROM resource WHERE ref >= ?', array('i', $cursor), 0)
            : (int) ps_value('SELECT COUNT(*) AS `value` FROM rights_manager_status WHERE dirty = 1', array(), 0),
    );
}

// Works for about $seconds. Only one process works at a time (database lock, released by the
// database itself when the process ends). Returns false when another process is working.
function rights_manager_work($seconds)
{
    if ((int) ps_value("SELECT GET_LOCK(CONCAT('rights_manager_', MD5(DATABASE())), 0) AS `value`", array(), 0) !== 1) {
        return false;
    }
    try {
        rights_manager_work_steps(microtime(true) + $seconds);
    } finally {
        ps_value("SELECT RELEASE_LOCK(CONCAT('rights_manager_', MD5(DATABASE()))) AS `value`", array(), 0);
    }
    return true;
}

function rights_manager_work_steps($end)
{
    // 1. links. pending: 1 = to do, 2 = being done; a change made meanwhile sets it to 1 again
    foreach (ps_query('SELECT DISTINCT kind, record FROM rights_manager_rule WHERE pending > 0') as $r) {
        $key = array('s', $r['kind'], 'i', (int) $r['record']);
        ps_query('UPDATE rights_manager_rule SET pending = 2 WHERE pending = 1 AND kind = ? AND record = ?', $key);
        if (!rights_manager_sync_record($r['kind'], (int) $r['record'], $end)) {
            return;
        }
        ps_query('UPDATE rights_manager_rule SET pending = 0 WHERE pending = 2 AND kind = ? AND record = ?', $key);
        if (microtime(true) > $end) {
            return;
        }
    }
    // 2. check of all resources, in the order of their numbers
    $cursor = (int) rights_manager_var('cursor', '0');
    while ($cursor > 0) {
        $refs = rights_manager_ints(ps_array('SELECT ref AS `value` FROM resource WHERE ref >= ? ORDER BY ref LIMIT ' . RIGHTS_MANAGER_CHUNK, array('i', $cursor)));
        if (!$refs) {
            foreach (array('status', 'link', 'exempt', 'confirm') as $t) { // resources deleted for good
                ps_query("DELETE FROM rights_manager_$t WHERE resource NOT IN (SELECT ref FROM resource)");
            }
            set_sysvar('rights_manager_cursor', null);
            set_sysvar('rights_manager_checked', (string) time());
            break;
        }
        rights_manager_update_status($refs);
        $cursor = end($refs) + 1;
        set_sysvar('rights_manager_cursor', (string) $cursor);
        if (microtime(true) > $end) {
            return;
        }
    }
    // 3. single resources
    while ($refs = rights_manager_ints(ps_array('SELECT resource AS `value` FROM rights_manager_status WHERE dirty = 1 LIMIT ' . RIGHTS_MANAGER_CHUNK))) {
        rights_manager_update_status($refs);
        if (microtime(true) > $end) {
            return;
        }
    }
}
