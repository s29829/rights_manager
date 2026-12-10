<?php
// Rights Manager - window "Assign" on the pages Collections, People and Faces (included by pages/setup.php).
// Collections: the tab decides what is assigned. People and Faces: a consent, everywhere or in chosen collections.
if (!isset($rules, $link, $h)) {
    exit;
}
$in_tree = $tab === 'collections';
$places  = rights_manager_places($rules);
$kinds   = $in_tree ? array('license' => 'Licence', 'consent' => 'Consent for everyone') + ($src['faces'] ? array('person' => 'Consent for selected people') : array()) : array('person' => '');
?>
<dialog id="rm-dialog" class="rm-dialog">
    <form method="post" action="<?php echo $h($self); ?>" enctype="multipart/form-data"><?php generateFormToken('rights_manager'); ?>
        <input type="hidden" name="tab" value="<?php echo $h($tab); ?>"><input type="hidden" name="people" value=""><input type="hidden" name="folders" value="">
        <?php if ($tab === 'faces') { ?><input type="hidden" name="show" value="<?php echo $h($str($_REQUEST['show'] ?? '')); ?>"><input type="hidden" name="person" value="<?php echo (int) $str($_REQUEST['person'] ?? ''); ?>"><input type="hidden" name="folder" value="<?php echo (int) $str($_REQUEST['folder'] ?? ''); ?>"><?php } ?>
        <h2>Assign to <span id="rm-target"></span></h2>
        <ul id="rm-targets" class="rm-targets" hidden></ul>
        <?php if ($in_tree) { ?>
            <div class="rm-dtabs" role="radiogroup" aria-label="What to assign"><?php foreach ($kinds as $kind => $label) { ?><label><input type="radio" name="kind" value="<?php echo $kind; ?>"<?php echo $kind === 'license' ? ' checked' : ''; ?> autocomplete="off"><?php echo $h($label); ?></label><?php } ?></div>
            <p data-kind="license">Covers the resources in the collection and everything below it.</p>
            <p data-kind="consent">Covers every person in the pictures, for example the participants of an event who all signed.</p>
            <?php if ($src['faces']) { ?>
            <div data-kind="person">
                <p>Covers only the people you select, in this collection and everything below it. There it replaces consents of these people that apply everywhere or to a collection above.</p>
                <fieldset class="rm-field"><legend>People in the collection</legend>
                    <div class="rm-row"><input type="text" id="rm-pick-search" placeholder="Name" aria-label="Search people" autocomplete="off"> <label><input type="checkbox" id="rm-pick-all" autocomplete="off"> Select all shown</label></div>
                    <div id="rm-pick" class="rm-pick"></div>
                    <small id="rm-pick-note"></small></fieldset>
            </div>
            <?php } ?>
        <?php } else { ?>
            <input type="hidden" name="kind" value="person">
            <fieldset class="rm-field"><legend>Where</legend>
                <label><input type="radio" name="where" value="all" checked autocomplete="off"> All resources with the person</label>
                <label><input type="radio" name="where" value="folders" autocomplete="off"> Only in these collections</label>
                <div id="rm-where" hidden>
                    <div id="rm-pick" class="rm-pick"></div>
                    <label><input type="checkbox" id="rm-pick-all" autocomplete="off"> Also show collections in which the person was not recognised yet</label>
                </div>
                <small id="rm-pick-note"></small>
                <p><small>The consent belongs to the person, not to a single picture. A consent for a collection also applies to everything below it and replaces the person's other consents there.</small></p>
            </fieldset>
        <?php } ?>
        <?php foreach ($kinds as $kind => $label) { ?>
            <label class="rm-field" data-kind="<?php echo $kind; ?>"><?php echo $kind === 'license' ? 'Licence' : 'Consent'; ?>
                <select name="record" autocomplete="off"><option value="0"><?php echo $kind === 'person' ? 'New - one consent per person' : 'New'; ?></option>
                <?php foreach ($kind === 'license' ? $licenses : $consents as $r) { if ($r['counts'] && $r['withdrawn'] === '') { ?><option value="<?php echo $r['ref']; ?>"><?php echo $h(rights_manager_option_text($r, $places)); ?></option><?php } } ?></select></label>
        <?php } ?>
        <div id="rm-new">
            <?php if ($in_tree) { ?><label class="rm-field" id="rm-name"><span id="rm-name-label">Licence holder</span> <input type="text" name="name" maxlength="200"></label><?php } ?>
            <label class="rm-field">Valid until (empty = no end date) <input type="date" name="expires"></label>
            <?php foreach ($kinds as $kind => $label) {
                $type = $kind === 'license' ? 'license' : 'consent'; ?>
                <fieldset class="rm-field" data-kind="<?php echo $kind; ?>"><legend>Use</legend><?php foreach (rights_manager_usages($type) as $u) { ?>
                    <label><input type="checkbox" name="usage[<?php echo $kind; ?>][]" value="<?php echo $h($u); ?>"> <?php echo $h(lang_or_i18n_get_translated($u, $type . '_usage-')); ?></label> <?php } ?></fieldset>
            <?php } ?>
            <label class="rm-field">Description / notes <input type="text" name="description" maxlength="1000"></label>
            <label class="rm-field" id="rm-doc">Document (scan) <input type="file" name="document"></label>
        </div>
        <p id="rm-preview" class="rm-preview" aria-live="polite"></p>
        <p class="rm-row"><button type="submit" name="action" value="assign" id="rm-submit">Assign</button> <button type="button" id="rm-cancel">Cancel</button></p>
    </form>
</dialog>
