<?php
// Rights Manager - people and the collections they appear in (since 1.04): the tables on the pages People and
// Faces, and the lists in the window "Assign". Parts that are loaded later come from pages/data.php.
require_once __DIR__ . '/faces.php';

function rights_manager_page_url(array $params)
{
    return get_plugin_path('rights_manager', true) . '/pages/setup.php?' . http_build_query($params);
}

// Folder (with sub-collections) or collection
function rights_manager_icon($folder)
{
    return '<svg class="rm-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="' . ($folder
        ? 'M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z'
        : 'M4 6H2v14a2 2 0 0 0 2 2h14v-2H4V6zm16-4H8a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2zm-1 9H9V9h10v2zm-4 4H9v-2h6v2zm4-8H9V5h10v2z') . '"/></svg>';
}

// Number of sub-collections: ref => n
function rights_manager_inside()
{
    $out = array();
    foreach (rights_manager_tree() as $node) {
        if ($node['path']) {
            $out[end($node['path'])] = ($out[end($node['path'])] ?? 0) + 1;
        }
    }
    return $out;
}

// Resources with at least one of these people in every featured collection, sub-collections included: ref => n
function rights_manager_people_folders(array $nodes)
{
    $tree = rights_manager_tree();
    $sets = array();
    foreach (array_chunk(array_values($nodes), 500) as $part) {
        foreach (ps_query(
            'SELECT DISTINCT cr.collection, f.resource' . rights_manager_faces_sql() . 'JOIN collection_resource cr ON cr.resource = f.resource WHERE f.node IN (' . ps_param_insert(count($part)) . ')',
            ps_param_fill($part, 'i')
        ) as $r) {
            $c = (int) $r['collection'];
            foreach (isset($tree[$c]) ? array_merge($tree[$c]['path'], array($c)) : array() as $f) {
                $sets[$f][(int) $r['resource']] = true; // a resource can be in several sub-collections: count it once
            }
        }
    }
    return array_map('count', $sets);
}

// Consents of a person. $own = rights_manager_person_rules()[node]
// $folder null: all of them, with the collection; otherwise those that count in this collection
function rights_manager_person_chips(array $own, $folder = null)
{
    $tree = rights_manager_tree();
    $out  = '';
    $more = 0;
    ksort($own); // "everywhere" first
    foreach ($folder === null ? array_keys($own) : rights_manager_closest($own, array($folder)) as $i => $f) {
        if ($folder === null && $i >= 5) {
            $more++;
            continue;
        }
        $name = $tree[$f]['name'] ?? 'deleted collection #' . $f;
        if ($folder === null) {
            $note = $f > 0 ? ' <small title="' . rights_manager_h(rights_manager_folder_name($f)) . '">only in ' . rights_manager_h($name) . '</small>' : (count($own) > 1 ? ' <small>all other resources</small>' : '');
        } else {
            $note = $f === (int) $folder ? '' : ' <small>' . ($f > 0 ? 'from ' . rights_manager_h($name) : 'applies everywhere') . '</small>';
        }
        foreach ($own[$f] as $rec) {
            // the use tells several consents of one person apart
            $out .= rights_manager_chip($rec, ($rec['usage'] !== '' ? ' <small>' . rights_manager_h($rec['usage']) . '</small>' : '') . ($note !== '' ? ' -' . $note : ''));
        }
    }
    return $out . ($more ? '<small>and in ' . $more . ' more collection(s)</small>' : '');
}

// Collections below a person in the table: one row each
function rights_manager_person_rows($node)
{
    $h      = 'rights_manager_h';
    $counts = rights_manager_people_folders(array($node));
    $own    = rights_manager_person_rules()[$node] ?? array();
    $name   = rights_manager_names()[$node] ?? 'Deleted name #' . $node;
    $inside = rights_manager_inside();
    $out    = '';
    // also collections without a picture yet, if the person has a consent there
    foreach (rights_manager_tree() as $ref => $n) {
        if (!isset($counts[$ref]) && !isset($own[$ref])) {
            continue;
        }
        $out .= '<tr class="rm-sub" data-of="' . $node . '"><td class="rm-check"></td>'
            . '<td class="rm-folder-cell" title="' . $h(rights_manager_folder_name($ref)) . '"><div class="rm-node"><span class="rm-guides" style="width:' . (18 * ($n['depth'] + 1)) . 'px"></span>'
            . '<span class="rm-leaf">' . rights_manager_icon(isset($inside[$ref])) . '<span>' . $h($n['name']) . '</span></span></div></td>'
            . '<td class="rm-num"><a href="' . $h(rights_manager_page_url(array('tab' => 'faces', 'show' => 'person', 'person' => $node, 'folder' => $ref))) . '" title="Show the faces">' . ($counts[$ref] ?? 0) . '</a></td><td></td>'
            . '<td>' . (rights_manager_person_chips($own, $ref) ?: '-') . '</td>'
            . '<td class="rm-act"><button type="button" class="rm-assign" data-people="' . $node . '" data-label="' . $h($name) . '" data-folders="' . $ref . '">Assign here</button></td></tr>';
    }
    return $out !== '' ? $out : '<tr class="rm-sub" data-of="' . $node . '"><td class="rm-check"></td><td colspan="5">This person is in no featured collection.</td></tr>';
}

// Window "Assign" for people: collections to choose from. $all: also those without these people
function rights_manager_pick_folders(array $nodes, $all)
{
    $h      = 'rights_manager_h';
    $counts = rights_manager_people_folders($nodes);
    $inside = rights_manager_inside();
    $out    = '';
    foreach (rights_manager_tree() as $ref => $n) {
        if ($all || isset($counts[$ref])) {
            $out .= '<label style="padding-left:' . (18 * $n['depth']) . 'px" title="' . $h(rights_manager_folder_name($ref)) . '"><input type="checkbox" value="' . $ref . '" data-path="' . implode(',', $n['path']) . '" autocomplete="off"> '
                . rights_manager_icon(isset($inside[$ref])) . '<span>' . $h($n['name']) . '</span> <small>' . ($counts[$ref] ?? 0) . '</small></label>';
        }
    }
    return $out;
}

// Window "Assign" for collections: people recognised there. array(html, number of people, unknown faces)
function rights_manager_pick_people(array $folders)
{
    $h   = 'rights_manager_h';
    $sub = array();
    foreach ($folders as $f) {
        $sub += array_flip(rights_manager_subtree($f));
    }
    $sub = array_keys($sub);
    if (!$sub || !rights_manager_sources()['faces']) {
        return array('', 0, 0);
    }
    $in     = ' AND f.resource IN (SELECT resource FROM collection_resource WHERE collection IN (' . ps_param_insert(count($sub)) . '))';
    $params = ps_param_fill($sub, 'i');
    $rows   = array();
    foreach (ps_query('SELECT f.node, COUNT(DISTINCT f.resource) AS c, MAX(f.ref) AS sample' . rights_manager_faces_sql() . 'WHERE f.node > 0' . $in . ' GROUP BY f.node', $params) as $r) {
        $rows[(int) $r['node']] = array((int) $r['c'], (int) $r['sample']);
    }
    $names = rights_manager_names();
    $rules = rights_manager_person_rules();
    $gone  = rights_manager_withdrawals('person');
    foreach ($rows as $node => $r) {
        $rows[$node][2] = $names[$node] ?? 'Deleted name #' . $node;
    }
    uasort($rows, function ($a, $b) { return strnatcasecmp($a[2], $b[2]); });
    $faces = rights_manager_faces_by_ref(array_slice(array_column($rows, 1), 0, 200)); // reading many previews takes time
    $out   = '';
    foreach ($rows as $node => $r) {
        $out .= '<label data-name="' . $h(mb_strtolower($r[2])) . '"><input type="checkbox" value="' . $node . '" autocomplete="off"> ' . (isset($faces[$r[1]]) ? rights_manager_face($faces[$r[1]], 40) : '')
            . '<span>' . $h($r[2]) . '</span> <small>' . $r[0] . '</small>'
            . (isset($gone[$node]) ? '<span class="rm-chip"><b>withdrawn</b></span>' : '')
            . (count($folders) === 1 ? '<span>' . rights_manager_person_chips($rules[$node] ?? array(), $folders[0]) . '</span>' : '') . '</label>';
    }
    $unknown = (int) ps_value('SELECT COUNT(*) AS `value`' . rights_manager_faces_sql() . 'WHERE (f.node IS NULL OR f.node = 0)' . $in, $params, 0);
    return array($out, count($rows), $unknown);
}

// Text of a record in the list of the window "Assign". One person can have several consents with the same name.
function rights_manager_option_text(array $rec, array $places)
{
    $list = $places[$rec['kind']][$rec['ref']] ?? array();
    return '#' . $rec['ref'] . ' ' . $rec['name'] . ($rec['expires'] !== '' ? ' (' . $rec['expires'] . ')' : '')
        . ($list ? ' - ' . implode(', ', array_slice($list, 0, 2)) . (count($list) > 2 ? ' ...' : '') : '');
}

// Collections to which the records are assigned: kind => record => [name, ...]
function rights_manager_places(array $rules)
{
    $tree = rights_manager_tree();
    $out  = array();
    foreach ($rules as $r) {
        $f = $r['scope'] === 'person' ? $r['folder'] : $r['target'];
        if (isset($tree[$f])) {
            $out[$r['kind']][$r['record']][$f] = $tree[$f]['name'];
        }
    }
    return $out;
}

// Search and table of people, as on the page Collections. $people: one page of rights_manager_people()
//   $o['hidden']   fields of the search form; $o['q'] text, $o['total'] number of people found
//   $o['options']  choices for "show" (value => label), $o['show'] the current one
//   $o['faces']    what a click on the number of resources opens: person, confirm
//   $o['extra']    HTML next to the number of people; $o['withdraw'] function for the button or null
function rights_manager_people_table(array $people, array $o)
{
    $h       = 'rights_manager_h';
    $rules   = rights_manager_person_rules();
    $gone    = rights_manager_withdrawals('person');
    $open    = rights_manager_unconfirmed();
    $samples = rights_manager_samples(array_keys($people)); ?>
    <form method="get" action="<?php echo $h($_SERVER['PHP_SELF']); ?>">
    <fieldset class="rm-filter">
        <legend>People <small>(<?php echo count($people); ?> of <?php echo (int) $o['total']; ?> shown)</small></legend>
        <?php foreach ($o['hidden'] as $k => $v) { ?><input type="hidden" name="<?php echo $h($k); ?>" value="<?php echo $h($v); ?>"><?php } ?>
        <label class="rm-search">Search people <input type="text" name="q" value="<?php echo $h($o['q']); ?>" placeholder="Name" autocomplete="off"></label>
        <div class="rm-row">
            <?php if (!empty($o['options'])) { ?><label>Show only: <select name="show"><?php foreach ($o['options'] as $v => $label) { ?>
                <option value="<?php echo $h($v); ?>"<?php echo (string) $v === $o['show'] ? ' selected' : ''; ?>><?php echo $h($label); ?></option><?php } ?></select></label><?php } ?>
            <button type="submit">Show</button>
            <?php if ($people) { ?><span>Collections: <button type="button" class="rm-link" id="rm-people-close">close all</button></span><?php } ?>
            <?php echo $o['extra'] ?? ''; ?>
            <button type="button" class="rm-assign rm-right" id="rm-assign-people" disabled>Assign consent to selected people</button>
        </div>
    </fieldset>
    </form>
    <div class="rm-scroll">
    <table class="rm-table rm-list rm-tree" id="rm-people">
        <thead><tr><th class="rm-check"><input type="checkbox" class="rm-all" aria-label="Select all" autocomplete="off"></th><th class="rm-folder-cell">Person</th><th class="rm-num">Resources</th><th class="rm-num">To confirm</th><th>Consent</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($people as $node => $p) { ?>
            <tr>
                <td class="rm-check"><input type="checkbox" class="rm-person" value="<?php echo $node; ?>" data-name="<?php echo $h($p['name']); ?>" aria-label="<?php echo $h($p['name']); ?>" autocomplete="off"></td>
                <td class="rm-folder-cell"><div class="rm-node"><button type="button" class="rm-toggle" data-person="<?php echo $node; ?>" aria-expanded="false" title="Show the collections of this person"><?php echo rights_manager_face($samples[$node] ?? null, 48); ?><span><?php echo $h($p['name']); ?></span></button>
                    <small class="rm-inside"><a href="<?php echo $h(rights_manager_page_url(array('tab' => 'faces', 'show' => 'person', 'person' => $node))); ?>" title="Faces, name and metadata of this person">Edit</a></small></div></td>
                <td class="rm-num"><a href="<?php echo $h(rights_manager_page_url(array('tab' => 'faces', 'show' => $o['faces'], 'person' => $node))); ?>" title="Show the faces"><?php echo $p['photos']; ?></a></td>
                <td class="rm-num"><?php if (!empty($open[$node])) { ?><a href="<?php echo $h(rights_manager_page_url(array('tab' => 'faces', 'show' => 'confirm', 'person' => $node))); ?>"><?php echo $open[$node]; ?></a><?php } else { ?>-<?php } ?></td>
                <td><?php if (isset($gone[$node])) { ?><span class="rm-chip"><b>Withdrawn <?php echo $h($gone[$node]['date']); ?></b> <?php echo $h($gone[$node]['reason']); ?></span><?php } ?><?php echo rights_manager_person_chips($rules[$node] ?? array()); ?></td>
                <td class="rm-act"><button type="button" class="rm-assign" data-people="<?php echo $node; ?>" data-label="<?php echo $h($p['name']); ?>">Assign</button> <?php echo $o['withdraw'] ? $o['withdraw']('person', $node, $p['name'], isset($gone[$node])) : ''; ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    </div>
    <?php if (!$people) { ?><p>No person matches.</p><?php }
}
