<?php
// Rights Manager - confirming face matches and naming unknown faces (since 1.02).
// Works on the data of ResourceSpace's Faces plugin: resource_face and the metadata field with the names.
require_once __DIR__ . '/ui.php';

// SQL: faces of resources that are not deleted, with c.resource = match confirmed
function rights_manager_faces_sql()
{
    return ' FROM resource_face f JOIN resource r ON r.ref = f.resource AND r.ref > 0 AND r.archive <> ' . (int) ($GLOBALS['resource_deletion_state'] ?? 3)
        . ' LEFT JOIN rights_manager_confirm c ON c.resource = f.resource AND c.node = f.node AND c.box = UNHEX(MD5(f.bbox)) ';
}

// People with matches to confirm: node => number of faces
function rights_manager_unconfirmed()
{
    $out = array();
    if (rights_manager_sources()['faces']) {
        foreach (ps_query('SELECT f.node, COUNT(*) AS c' . rights_manager_faces_sql() . 'WHERE f.node > 0 AND c.resource IS NULL GROUP BY f.node') as $r) {
            $out[(int) $r['node']] = (int) $r['c'];
        }
    }
    return $out;
}

function rights_manager_unknown_count()
{
    return rights_manager_sources()['faces'] ? (int) ps_value('SELECT COUNT(*) AS `value`' . rights_manager_faces_sql() . 'WHERE (f.node IS NULL OR f.node = 0)', array(), 0) : 0;
}

// Faces for a page. $where: unknown, open (matches of $node to confirm), confirmed (of $node), person (all of $node)
// $folder: only in this featured collection and below, 0 = all. $total: number of faces on all pages
function rights_manager_face_list($where, $node, $page, $per, $folder = 0, &$total = null)
{
    $sub    = $folder > 0 ? rights_manager_subtree($folder) : array();
    $params = array_merge($where === 'unknown' ? array() : array('i', (int) $node), ps_param_fill($sub, 'i'));
    $sql    = array(
        'unknown'   => '(f.node IS NULL OR f.node = 0)',
        'open'      => 'f.node = ? AND c.resource IS NULL',
        'confirmed' => 'f.node = ? AND c.resource IS NOT NULL',
        'person'    => 'f.node = ?',
    )[$where] . ($sub ? ' AND f.resource IN (SELECT resource FROM collection_resource WHERE collection IN (' . ps_param_insert(count($sub)) . '))' : '');
    $total = (int) ps_value('SELECT COUNT(*) AS `value`' . rights_manager_faces_sql() . 'WHERE ' . $sql, $params, 0);
    return ps_query(
        'SELECT f.ref, f.resource, f.bbox, f.node, c.resource AS confirmed' . rights_manager_faces_sql() . 'WHERE ' . $sql . ' ORDER BY f.ref DESC LIMIT ' . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per),
        $params
    );
}

// Faces by number: ref => [ref, resource, bbox, node]
function rights_manager_faces_by_ref(array $refs)
{
    $out  = array();
    $refs = array_values(array_unique(rights_manager_ints($refs)));
    foreach (array_chunk($refs, 500) as $part) {
        foreach (ps_query('SELECT f.ref, f.resource, f.bbox, f.node' . rights_manager_faces_sql() . 'WHERE f.ref IN (' . ps_param_insert(count($part)) . ')', ps_param_fill($part, 'i')) as $r) {
            $out[(int) $r['ref']] = array('ref' => (int) $r['ref'], 'resource' => (int) $r['resource'], 'bbox' => $r['bbox'], 'node' => (int) $r['node']);
        }
    }
    return $out;
}

// Similar faces from the service of the Faces plugin: face ref => similarity, best first. null = no answer
function rights_manager_similar($face)
{
    $url = (string) ($GLOBALS['faces_service_endpoint'] ?? '');
    if ($url === '' || !function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url . '/find_similar_faces');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => array('Content-Type: application/json', 'Expect:'),
        CURLOPT_POSTFIELDS     => json_encode(array(
            'db' => $GLOBALS['mysql_db'], 'ref' => (int) $face, 'threshold' => (float) ($GLOBALS['faces_match_threshold'] ?? 0.3), 'k' => 200,
        )),
    ));
    $answer = curl_exec($ch);
    $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);
    $rows = $code === 200 ? json_decode((string) $answer, true) : null;
    if (!is_array($rows)) {
        return null;
    }
    $out = array();
    foreach ($rows as $r) {
        if (isset($r['ref'], $r['similarity'])) {
            $out[(int) $r['ref']] = (float) $r['similarity'];
        }
    }
    unset($out[(int) $face]);
    arsort($out);
    return $out;
}

// Stores "a person checked this match" for faces that have a name
function rights_manager_confirm(array $faces)
{
    $faces = array_filter(rights_manager_faces_by_ref($faces), function ($f) { return $f['node'] > 0; });
    foreach (array_chunk(array_keys($faces), 500) as $part) {
        ps_query(
            'INSERT IGNORE INTO rights_manager_confirm (resource, node, box, created_by, created)
             SELECT resource, node, UNHEX(MD5(bbox)), ?, NOW() FROM resource_face WHERE node > 0 AND ref IN (' . ps_param_insert(count($part)) . ')',
            array_merge(array('i', (int) ($GLOBALS['userref'] ?? 0)), ps_param_fill($part, 'i'))
        );
    }
    if ($faces) {
        rights_manager_log('Face matches confirmed: ' . rights_manager_faces_text($faces));
        rights_manager_update_status(array_column($faces, 'resource'));
    }
    return count($faces);
}

// Gives faces a name ($node) or takes a wrong name away ($node = 0). Only for resources the user may edit.
// Returns array(changed, skipped).
function rights_manager_name_faces(array $faces, $node)
{
    $node  = (int) $node;
    $done  = array();
    $skip  = 0;
    $nodes = array($node => true); // rules of these people have to be checked
    foreach (rights_manager_faces_by_ref($faces) as $ref => $f) {
        if (!get_edit_access($f['resource']) || ($node > 0 && add_resource_nodes($f['resource'], array($node)) === false)) {
            $skip++;
            continue;
        }
        ps_query('UPDATE resource_face SET node = ? WHERE ref = ?', array('i', $node, 'i', $ref));
        if ($f['node'] > 0 && $f['node'] !== $node) {
            $nodes[$f['node']] = true;
            // the name also leaves the metadata field, unless another face in the picture has it
            if ((int) ps_value('SELECT COUNT(*) AS `value` FROM resource_face WHERE resource = ? AND node = ?', array('i', $f['resource'], 'i', $f['node']), 0) === 0) {
                delete_resource_nodes($f['resource'], array($f['node']));
            }
        }
        $done[$ref] = $f;
    }
    if ($done) {
        $name = $node > 0 ? rights_manager_tr(ps_value('SELECT name AS `value` FROM node WHERE ref = ?', array('i', $node), '')) : '';
        rights_manager_log(($node > 0 ? 'Faces named "' . $name . '": ' : 'Names removed from faces: ') . rights_manager_faces_text($done));
        foreach (array_keys(array_filter($nodes)) as $n) {
            rights_manager_person_changed($n);
        }
        if ($node > 0) {
            rights_manager_confirm(array_keys($done)); // named by a person
        } else {
            rights_manager_update_status(array_column($done, 'resource'));
        }
    }
    return array(count($done), $skip);
}

function rights_manager_faces_text(array $faces)
{
    $refs = array_values(array_unique(array_column($faces, 'resource')));
    return count($faces) . ' in resources ' . implode(', ', array_slice($refs, 0, 50)) . (count($refs) > 50 ? ' ...' : '');
}

// Names in the metadata field of the Faces plugin: node => name
function rights_manager_names()
{
    $out = array();
    foreach (ps_query('SELECT ref, name FROM node WHERE resource_type_field = ?', array('i', (int) ($GLOBALS['faces_tag_field'] ?? 0))) as $r) {
        $out[(int) $r['ref']] = rights_manager_tr($r['name']);
    }
    asort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

// Finds a person by name, or creates the name. Returns the node or 0.
function rights_manager_find_person($name, $create, &$error)
{
    $error = '';
    $name  = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
    if ($name === '') {
        $error = 'Enter a name.';
        return 0;
    }
    foreach (rights_manager_names() as $node => $known) {
        if (mb_strtolower($known) === mb_strtolower($name)) {
            return $node;
        }
    }
    if (!$create) {
        $error = 'There is no person "' . $name . '" yet. Tick "new person" to add the name.';
        return 0;
    }
    if (!rights_manager_name_ok($name)) {
        $error = 'The name is too long or contains a comma, ~ or |.';
        return 0;
    }
    $node = (int) set_node(null, (int) ($GLOBALS['faces_tag_field'] ?? 0), $name, null, '');
    if ($node <= 0) {
        $error = 'ResourceSpace did not create the name. Check the metadata field in the settings of the Faces plugin.';
    }
    return $node;
}

// Comma, ~ and | are separators in ResourceSpace
function rights_manager_name_ok($name)
{
    return mb_strlen($name) <= 200 && strpbrk($name, ',~|') === false;
}

// ---------------------------------------------------------------------------
// Names and metadata of a person (since 1.03)
// ---------------------------------------------------------------------------

// The newest face of each person: node => face
function rights_manager_samples(array $nodes)
{
    if (!$nodes) {
        return array();
    }
    $rows = ps_query('SELECT MAX(f.ref) AS ref' . rights_manager_faces_sql() . 'WHERE f.node IN (' . ps_param_insert(count($nodes)) . ') GROUP BY f.node', ps_param_fill(array_values($nodes), 'i'));
    return array_column(rights_manager_faces_by_ref(array_column($rows, 'ref')), null, 'node');
}

// Number of pictures with the person: array(all, with a confirmed match)
function rights_manager_person_pictures($node)
{
    $r = ps_query('SELECT COUNT(DISTINCT f.resource) AS c, COUNT(DISTINCT c.resource) AS ok' . rights_manager_faces_sql() . 'WHERE f.node = ?', array('i', (int) $node))[0];
    return array((int) $r['c'], (int) $r['ok']);
}

// Renames the option of the metadata field: the new name appears in every resource that has it.
// Returns false and $error when nothing was changed.
function rights_manager_rename_person($node, $name, &$error)
{
    $error = '';
    $node  = (int) $node;
    $field = (int) ($GLOBALS['faces_tag_field'] ?? 0);
    $name  = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
    $old   = ps_query('SELECT name, parent FROM node WHERE ref = ? AND resource_type_field = ?', array('i', $node, 'i', $field));
    if (!$old) {
        $error = 'This name does not exist any more.';
    } elseif (!metadata_field_edit_access($field)) {
        $error = 'You may not edit the metadata field with the names.';
    } elseif ($name === '' || !rights_manager_name_ok($name)) {
        $error = $name === '' ? 'Enter a name.' : 'The name is too long or contains a comma, ~ or |.';
    } else {
        foreach (rights_manager_names() as $other => $known) {
            if ($other !== $node && mb_strtolower($known) === mb_strtolower($name)) {
                $error = 'There is already a person "' . $known . '". To join them, select the faces below and save them under this name.';
            }
        }
    }
    if ($error !== '' || $name === (string) $old[0]['name']) {
        return $error === '';
    }
    if ((int) set_node($node, $field, $name, $old[0]['parent'], '') !== $node) {
        $error = 'ResourceSpace did not change the name.';
        return false;
    }
    // ResourceSpace keeps a copy of some fields in the table resource
    if (in_array($field, get_resource_table_joins())) {
        set_time_limit(600);
        foreach (ps_array('SELECT resource AS `value` FROM resource_node WHERE node = ? AND resource > 0', array('i', $node)) as $r) {
            $names = array_column(get_resource_nodes((int) $r, $field, true), 'name');
            update_resource_field_column((int) $r, $field, implode($GLOBALS['field_column_string_separator'], $names));
        }
    }
    log_activity('Rights Manager: person renamed', LOG_CODE_EDITED, $name, 'node', 'name', $node, null, (string) $old[0]['name']);
    rights_manager_log('Person renamed: "' . rights_manager_tr($old[0]['name']) . '" is now "' . $name . '"');
    return true;
}

// Metadata fields that can be filled in for a person: ref => [title, type]. The field with the names is
// left out, because it has to agree with the faces.
function rights_manager_meta_fields()
{
    $out   = array();
    $types = array(
        FIELD_TYPE_TEXT_BOX_SINGLE_LINE, FIELD_TYPE_TEXT_BOX_MULTI_LINE, FIELD_TYPE_TEXT_BOX_LARGE_MULTI_LINE,
        FIELD_TYPE_CHECK_BOX_LIST, FIELD_TYPE_DROP_DOWN_LIST, FIELD_TYPE_RADIO_BUTTONS, FIELD_TYPE_DYNAMIC_KEYWORDS_LIST,
    );
    foreach (get_resource_type_fields('', 'ref', 'asc', '', $types) as $f) {
        $ref = (int) $f['ref'];
        if ($ref !== (int) ($GLOBALS['faces_tag_field'] ?? 0) && metadata_field_view_access($ref) && metadata_field_edit_access($ref)) {
            $out[$ref] = array('title' => rights_manager_tr($f['title']), 'type' => (int) $f['type']);
        }
    }
    uasort($out, function ($a, $b) { return strnatcasecmp($a['title'], $b['title']); });
    return $out;
}

// Options of a list field for the text entered: node => name as stored. New dynamic keywords are created.
function rights_manager_meta_options($field, $type, $value, &$error)
{
    $known = array();
    $names = array();
    foreach (ps_query('SELECT ref, name FROM node WHERE resource_type_field = ? ORDER BY ref DESC', array('i', $field)) as $r) {
        $known[mb_strtolower(rights_manager_tr($r['name']))] = (int) $r['ref'];
        $names[(int) $r['ref']] = (string) $r['name'];
    }
    $out   = array();
    $parts = isset($known[mb_strtolower($value)]) ? array($value) : array_filter(array_map('trim', explode(',', $value)), 'strlen');
    if (!$parts) {
        $error = 'Enter a value.';
    } elseif (count($parts) > 1 && in_array($type, array(FIELD_TYPE_DROP_DOWN_LIST, FIELD_TYPE_RADIO_BUTTONS), true)) {
        $error = 'This field can have only one value.';
    } else {
        // check everything before a keyword is created
        foreach ($parts as $p) {
            if (!isset($known[mb_strtolower($p)]) && ($type !== FIELD_TYPE_DYNAMIC_KEYWORDS_LIST || checkperm('bdk' . $field) || !rights_manager_name_ok($p))) {
                $error = 'The field has no option "' . $p . '", and it cannot be added here.';
                return array();
            }
        }
        foreach ($parts as $p) {
            $node = $known[mb_strtolower($p)] ?? (int) set_node(null, $field, $p, null, '');
            if ($node <= 0) {
                $error = 'ResourceSpace did not add the option "' . $p . '".';
                return array();
            }
            $known[mb_strtolower($p)] = $node;
            $out[$node]               = $names[$node] ?? $p;
        }
    }
    return $out;
}

// Writes the value into one resource. Returns changed, same or skipped.
function rights_manager_meta_write($resource, $field, $type, $value, array $options, $add)
{
    if (!get_edit_access($resource)) {
        return 'skipped';
    }
    $errors = array();
    $now    = get_resource_nodes($resource, $field, true);
    if ($options) {
        $have = rights_manager_ints(array_column($now, 'ref'));
        $want = array_keys($options);
        if (!array_diff($want, $have) && ($add || count($have) === count($want))) {
            return 'same';
        }
        if ($add) {
            if ($have && in_array($type, array(FIELD_TYPE_DROP_DOWN_LIST, FIELD_TYPE_RADIO_BUTTONS), true)) {
                return 'skipped'; // only one value fits and there is one already
            }
            $ok = update_field($resource, $field, implode(',', array_unique(array_merge($have, $want))), $errors, true, true);
        } else {
            // names, because update_field() does not take old options away when it gets numbers
            $text = count($options) > 1 ? implode(NODE_NAME_STRING_SEPARATOR, $options) : '"' . str_replace('"', '""', reset($options)) . '"';
            $ok   = update_field($resource, $field, $text, $errors);
        }
    } else {
        $old = trim((string) ($now[0]['name'] ?? ''));
        if ($add && $old !== '') {
            $parts = array_map('mb_strtolower', array_map('trim', preg_split('/[,;\r\n]+/', $old)));
            if (in_array(mb_strtolower($value), $parts, true) || mb_strtolower($old) === mb_strtolower($value)) {
                return 'same';
            }
            // a value that contains commas itself
            if (strpbrk($value, ",;\n") !== false && mb_stripos($old, $value) !== false) {
                return 'same';
            }
            $value = $old . ($type === FIELD_TYPE_TEXT_BOX_SINGLE_LINE ? ', ' : "\n") . $value;
        }
        if ($old === $value) {
            return 'same';
        }
        $ok = update_field($resource, $field, $value, $errors);
    }
    return $ok ? 'changed' : 'skipped';
}

// Writes a value into a metadata field of the pictures with a person, for $seconds. The page calls this
// again with the last resource ($after) until nothing is left.
function rights_manager_meta_step(array $in, $seconds)
{
    $person = (int) $in['person'];
    $field  = (int) $in['field'];
    $after  = max(0, (int) $in['after']);
    $value  = trim(str_replace("\r\n", "\n", $in['value']));
    $add    = $in['mode'] !== 'replace';
    $fields = rights_manager_meta_fields();
    $name   = rights_manager_names()[$person] ?? null;
    $error  = '';
    if ($name === null || !isset($fields[$field])) {
        $error = $name === null ? 'This name does not exist any more.' : 'Choose a metadata field.';
    } elseif ($value === '' || mb_strlen($value) > 2000) {
        $error = $value === '' ? 'Enter a value.' : 'The value is too long.';
    }
    $type    = $fields[$field]['type'] ?? 0;
    $options = array();
    if ($error === '' && in_array($type, $GLOBALS['FIXED_LIST_FIELD_TYPES'])) {
        $options = rights_manager_meta_options($field, $type, $value, $error);
    }
    if ($error !== '') {
        return array('error' => $error);
    }
    $from = rights_manager_faces_sql() . 'WHERE f.node = ? AND f.resource > ?' . ($in['scope'] === 'confirmed' ? ' AND c.resource IS NOT NULL' : '');
    $left = function ($after) use ($from, $person) {
        return (int) ps_value('SELECT COUNT(DISTINCT f.resource) AS `value`' . $from, array('i', $person, 'i', $after), 0);
    };
    if ($after === 0) {
        rights_manager_log('Metadata of "' . $name . '": ' . ($add ? 'add' : 'replace with') . ' "' . $value . '" in the field ' . $fields[$field]['title'] . ' (#' . $field . ') of ' . $left(0) . ' resource(s)');
    }
    $out = array('changed' => 0, 'same' => 0, 'skipped' => 0);
    $end = microtime(true) + $seconds;
    foreach (ps_array('SELECT DISTINCT f.resource AS `value`' . $from . ' ORDER BY f.resource LIMIT 200', array('i', $person, 'i', $after)) as $r) {
        $out[rights_manager_meta_write((int) $r, $field, $type, $value, $options, $add)]++;
        $after = (int) $r;
        if (microtime(true) > $end) {
            break;
        }
    }
    return $out + array('after' => $after, 'left' => $left($after));
}
