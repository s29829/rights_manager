<?php
// Rights Manager - page "Faces": confirm matches, name unknown faces, names and metadata of people (included by pages/setup.php)
if (!isset($rules, $link, $h)) {
    exit;
}
$show    = $str($_REQUEST['show'] ?? '');
$show    = in_array($show, array('unknown', 'person'), true) ? $show : 'confirm';
$person  = (int) $str($_REQUEST['person'] ?? '');
$face    = (int) $str($_REQUEST['face'] ?? '');
$folder  = (int) $str($_REQUEST['folder'] ?? '');
$folder  = isset($tree[$folder]) ? $folder : 0;
$per     = 60;
$open    = rights_manager_unconfirmed();
$unknown = rights_manager_unknown_count();
$names   = rights_manager_names();
// one face with a check box; $note = text below, $in = featured collections of the resource
$card    = function (array $f, $checked, $note = '', array $in = array()) use ($h, $baseurl_short) { ?>
    <div class="rm-card">
        <label><input type="checkbox" name="faces[]" value="<?php echo (int) $f['ref']; ?>"<?php echo $checked ? ' checked' : ''; ?> data-folders="<?php echo implode(',', $in); ?>" autocomplete="off"> <?php echo rights_manager_face($f, 130); ?></label>
        <small><a class="rm-plain" href="<?php echo $h($baseurl_short . 'pages/view.php?ref=' . (int) $f['resource']); ?>">Resource <?php echo (int) $f['resource']; ?></a> <?php echo $note; ?></small>
    </div>
<?php };
// consent for the person of the selected faces, in the collections of these pictures
$assign  = function () use ($h, $person, $names) { ?>
    <button type="button" class="rm-assign" data-faces="1" data-people="<?php echo $person; ?>" data-label="<?php echo $h($names[$person] ?? '#' . $person); ?>">Assign consent for selected faces</button>
<?php };
// faces of one person: featured collections and the consents that count in each picture
$cards   = function (array $faces) use ($card, $person, $h) {
    $refs    = array_values(array_unique(array_map('intval', array_column($faces, 'resource'))));
    $in      = rights_manager_memberships($refs);
    $applies = rights_manager_person_lookup($refs);
    foreach ($faces as $f) {
        $has = array_map(function ($c) use ($h) { return '<span title="' . $h($c['name']) . '">#' . $c['ref'] . '</span> ' . rights_manager_validity_html($c['expires']); }, $applies((int) $f['resource'], $person));
        $card($f, false, '<br>' . ($f['confirmed'] === null ? 'not confirmed' : 'confirmed') . '<br>Consent: ' . ($has ? implode(', ', $has) : 'none'), $in[(int) $f['resource']] ?? array());
    }
};
?>
<p class="rm-row">
    <a href="<?php echo $link(array('tab' => 'faces', 'show' => 'confirm')); ?>"<?php echo $show === 'confirm' ? ' class="rm-now"' : ''; ?>>Confirm matches (<?php echo array_sum($open); ?>)</a>
    <a href="<?php echo $link(array('tab' => 'faces', 'show' => 'unknown')); ?>"<?php echo $show === 'unknown' ? ' class="rm-now"' : ''; ?>>Unknown faces (<?php echo $unknown; ?>)</a>
    <a href="<?php echo $link(array('tab' => 'faces', 'show' => 'person')); ?>"<?php echo $show === 'person' ? ' class="rm-now"' : ''; ?>>Names and metadata</a>
</p>
<datalist id="rm-names-list"><?php foreach ($show !== 'confirm' && $person + $face > 0 ? array_slice($names, 0, 3000, true) : array() as $n2) { ?><option value="<?php echo $h($n2); ?>"><?php } ?></datalist>

<?php if ($show === 'confirm' && $person <= 0) { ?>
    <p>The Faces plugin can name faces by similarity. Click the number in the column To confirm and check the faces: only confirmed matches clear a resource.</p>
    <?php if (!$open) { ?><p>Nothing to confirm.</p><?php } ?>
    <?php
    $q      = $str($_GET['q'] ?? '');
    $people = array_filter(array_intersect_key(rights_manager_people(), $open), function ($p) use ($q) { return $q === '' || mb_stripos($p['name'], $q) !== false; });
    $total  = count($people);
    if ($open) {
        rights_manager_people_table(array_slice($people, ($page - 1) * $per, $per, true), array('hidden' => array('tab' => 'faces', 'show' => 'confirm'), 'q' => $q, 'total' => $total, 'faces' => 'confirm', 'withdraw' => null));
    }
    $pager($total, $per, $page, array('tab' => 'faces', 'show' => 'confirm', 'q' => $q)); ?>

<?php } elseif ($show === 'confirm') {
    $known = rights_manager_face_list('confirmed', $person, 1, 6);
    $faces = rights_manager_face_list('open', $person, $page, $per); ?>
    <h2><?php echo $h($names[$person] ?? 'Deleted name #' . $person); ?></h2>
    <p><a href="<?php echo $link(array('tab' => 'faces', 'show' => 'person', 'person' => $person)); ?>">Change the name or metadata</a></p>
    <?php if ($known) { ?><p class="rm-row">Already confirmed: <?php foreach ($known as $f) { echo rights_manager_face($f); } ?></p><?php } ?>
    <?php if (!$faces) { ?><p>Nothing to confirm for this person. <a href="<?php echo $link(array('tab' => 'faces', 'show' => 'confirm')); ?>">Next person</a></p><?php } else { ?>
    <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="confirm"><input type="hidden" name="person" value="<?php echo $person; ?>">
        <div class="rm-row rm-box"><label><input type="checkbox" class="rm-all" autocomplete="off"> Select all on this page</label>
            <button type="submit" name="action" value="face_confirm">Confirm: this is the person</button>
            <button type="submit" name="action" value="face_reject">Not this person</button>
            <?php $assign(); ?>
            <small>"Not this person" makes the face unknown and takes the name out of the metadata of the resource, unless another face has it.</small></div>
        <div class="rm-grid"><?php $cards($faces); ?></div>
    </form>
    <?php $pager($open[$person] ?? 0, $per, $page, array('tab' => 'faces', 'show' => 'confirm', 'person' => $person)); ?>
    <?php } ?>

<?php } elseif ($show === 'person' && $person <= 0) {
    $q       = $str($_GET['q'] ?? '');
    $people  = array_filter(rights_manager_people(), function ($p) use ($q) { return $q === '' || mb_stripos($p['name'], $q) !== false; });
    $total   = count($people);
    $people  = array_slice($people, ($page - 1) * $per, $per, true);
    ?>
    <p>Click <b>Edit</b> to change the name in all pictures, or to write a nickname or other metadata into all pictures of a person.</p>
    <?php rights_manager_people_table($people, array('hidden' => array('tab' => 'faces', 'show' => 'person'), 'q' => $q, 'total' => $total, 'faces' => 'person', 'withdraw' => null)); ?>
    <?php $pager($total, $per, $page, array('tab' => 'faces', 'show' => 'person', 'q' => $q)); ?>

<?php } elseif ($show === 'person') {
    list($pictures, $sure) = rights_manager_person_pictures($person);
    $tagged = (int) ps_value('SELECT COUNT(DISTINCT resource) AS `value` FROM resource_node WHERE node = ? AND resource > 0', array('i', $person), 0);
    $faces  = rights_manager_face_list('person', $person, $page, $per, $folder, $count);
    $auto   = $str($_GET['assign'] ?? ''); // after "Save name and assign consent"
    $auto   = $auto === '' ? null : implode(',', array_filter($ints($auto), function ($f) use ($tree) { return isset($tree[$f]); })); ?>
    <p><a href="<?php echo $link(array('tab' => 'faces', 'show' => 'person')); ?>">&lt; All people</a></p>
    <h2><?php echo $h($names[$person] ?? 'Deleted name #' . $person); ?></h2>
    <?php if (isset($names[$person])) { ?>
    <p>Consents: <?php echo rights_manager_person_chips(rights_manager_person_rules()[$person] ?? array()) ?: 'none'; ?>
        <?php if ($count > 0 || $folder > 0) { ?><button type="button" class="rm-assign" data-people="<?php echo $person; ?>" data-label="<?php echo $h($names[$person]); ?>"<?php echo $auto !== null ? ' data-auto="1"' . ($auto !== '' ? ' data-folders="' . $h($auto) . '"' : '') : ''; ?>>Assign consent</button><?php } ?></p>
    <div class="rm-cols">
        <form method="post" action="<?php echo $h($self); ?>" class="rm-box"><?php generateFormToken('rights_manager'); ?>
            <input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="person"><input type="hidden" name="person" value="<?php echo $person; ?>">
            <h2>Name</h2>
            <label class="rm-field">Name of this person <input type="text" name="new_name" maxlength="200" required autocomplete="off" value="<?php echo $h($names[$person]); ?>"></label>
            <p><button type="submit" name="action" value="person_rename">Rename in all resources (<?php echo $tagged; ?>)</button></p>
            <small>Faces, consents and rules stay with the person. Names of existing consents are not changed.</small>
        </form>
        <form id="rm-meta" class="rm-box"><input type="hidden" name="person" value="<?php echo $person; ?>">
            <h2>Metadata</h2>
            <label class="rm-field">Field <select name="field" required><option value="">Choose a field</option><?php foreach (rights_manager_meta_fields() as $ref => $f) { ?>
                <option value="<?php echo $ref; ?>"><?php echo $h($f['title'] . ' (#' . $ref . ')'); ?></option><?php } ?></select></label>
            <label class="rm-field">Value, e.g. a nickname <input type="text" name="value" maxlength="2000" required autocomplete="off"></label>
            <p class="rm-row"><label><input type="radio" name="mode" value="add" checked> Add to existing values</label> <label><input type="radio" name="mode" value="replace"> Replace existing values</label></p>
            <label class="rm-field">In <select name="scope"><option value="all" data-count="<?php echo $pictures; ?>">all resources with this person (<?php echo $pictures; ?>)</option>
                <option value="confirmed" data-count="<?php echo $sure; ?>">only resources with a confirmed match (<?php echo $sure; ?>)</option></select></label>
            <p><button type="submit">Write metadata</button></p>
            <p id="rm-meta-text" class="rm-preview" aria-live="polite" hidden></p>
            <small>In fields with a list, separate several values with commas. The log of each resource shows the change.</small>
        </form>
    </div>
    <?php } ?>
    <form method="get" action="<?php echo $h($self); ?>" class="rm-row"><input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="person"><input type="hidden" name="person" value="<?php echo $person; ?>">
        Faces in <?php $choose($folder); ?> <button type="submit">Show</button> <span><?php echo $count; ?> face(s)</span></form>
    <?php if (!$faces) { ?><p>No faces have this name<?php echo $folder > 0 ? ' in this collection' : ''; ?>.</p><?php } else { ?>
    <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="person"><input type="hidden" name="person" value="<?php echo $person; ?>"><input type="hidden" name="folder" value="<?php echo $folder; ?>">
        <div class="rm-row rm-box"><label><input type="checkbox" class="rm-all" autocomplete="off"> Select all on this page</label>
            <label>Selected faces are <input type="text" name="name" maxlength="200" list="rm-names-list" autocomplete="off" placeholder="Name"></label>
            <label><input type="checkbox" name="create" value="1"> new person</label>
            <button type="submit" name="action" value="face_name">Save name</button>
            <button type="submit" name="action" value="face_reject">Not this person</button>
            <?php $assign(); ?>
            <small>A new name changes only the selected faces and is confirmed.</small></div>
        <div class="rm-grid"><?php $cards($faces); ?></div>
    </form>
    <?php $pager($count, $per, $page, array('tab' => 'faces', 'show' => 'person', 'person' => $person, 'folder' => $folder)); ?>
    <?php } ?>

<?php } elseif ($face <= 0) {
    $faces = rights_manager_face_list('unknown', 0, $page, $per, $folder, $count); ?>
    <p>Click <b>Find similar</b> to see the same person in other pictures and name all these faces together. A consent can be assigned as soon as the face has a name.</p>
    <form method="get" action="<?php echo $h($self); ?>" class="rm-row"><input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="unknown">
        Unknown faces in <?php $choose($folder); ?> <button type="submit">Show</button> <span><?php echo $count; ?> face(s)</span></form>
    <?php if (!$count) { ?><p>There are no unknown faces<?php echo $folder > 0 ? ' in this collection' : ''; ?>.</p><?php } ?>
    <div class="rm-grid"><?php foreach ($faces as $f) { ?>
        <div class="rm-card"><?php echo rights_manager_face($f, 130); ?>
            <a class="rm-plain" href="<?php echo $link(array('tab' => 'faces', 'show' => 'unknown', 'face' => (int) $f['ref'], 'folder' => $folder)); ?>">Find similar</a>
            <small><a class="rm-plain" href="<?php echo $h($baseurl_short . 'pages/view.php?ref=' . (int) $f['resource']); ?>">Resource <?php echo (int) $f['resource']; ?></a></small></div>
    <?php } ?></div>
    <?php $pager($count, $per, $page, array('tab' => 'faces', 'show' => 'unknown', 'folder' => $folder)); ?>

<?php } else {
    $first   = rights_manager_faces_by_ref(array($face))[$face] ?? null;
    $scores  = $first ? rights_manager_similar($face) : array();
    $similar = rights_manager_faces_by_ref(array_keys($scores ?? array())); // names from the database: the service keeps old ones for up to an hour
    $sure    = (float) ($GLOBALS['faces_tag_threshold'] ?? 0.5);
    $people  = array(); // node => number of similar faces
    foreach ($scores ?? array() as $ref => $score) {
        if ($score >= $sure && !empty($similar[$ref]['node'])) {
            $people[$similar[$ref]['node']] = ($people[$similar[$ref]['node']] ?? 0) + 1;
        }
    }
    arsort($people); ?>
    <p><a href="<?php echo $link(array('tab' => 'faces', 'show' => 'unknown', 'folder' => $folder)); ?>">&lt; All unknown faces</a></p>
    <?php if (!$first) { ?><p>This face does not exist any more.</p><?php } else {
        if ($scores === null) { ?><div class="rm-note">The service of the Faces plugin does not answer, so similar faces cannot be found. You can still name this face.</div><?php } ?>
    <form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="faces"><input type="hidden" name="show" value="unknown"><input type="hidden" name="face" value="<?php echo $face; ?>"><input type="hidden" name="folder" value="<?php echo $folder; ?>">
        <div class="rm-row rm-box">
            <label>Selected faces are <input type="text" name="name" maxlength="200" list="rm-names-list" autocomplete="off" placeholder="Name"></label>
            <label><input type="checkbox" name="create" value="1"> new person</label>
            <button type="submit" name="action" value="face_name">Save name</button>
            <?php if ($src['consent']) { ?><label><input type="checkbox" name="then_assign" value="1"> then assign a consent</label><?php } ?>
        </div>
        <div class="rm-grid"><?php
            $card($first, true, '<b>this face</b>');
            foreach ($scores ?? array() as $ref => $score) {
                if (isset($similar[$ref]) && $similar[$ref]['node'] <= 0) {
                    $card($similar[$ref], $score >= $sure, round(100 * $score) . '%');
                }
            } ?></div>
    </form>
    <?php if ($people) { ?>
        <p>Similar faces already have these names - click to use one:
        <?php foreach (array_slice($people, 0, 5, true) as $node => $c) { if (isset($names[$node])) { ?><button type="button" class="rm-use-name" data-name="<?php echo $h($names[$node]); ?>"><?php echo $h($names[$node]); ?> (<?php echo $c; ?>)</button> <?php } } ?></p>
    <?php } ?>
    <p><small>Faces with at least <?php echo round(100 * $sure); ?>% similarity are ticked. Check them: you confirm every face you save.</small></p>
    <?php }
} ?>
