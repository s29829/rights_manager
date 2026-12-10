<?php
// Rights Manager - page "File names" (included by pages/setup.php)
if (!isset($rules, $link, $h)) {
    exit;
}
$config  = $action === 'names' ? rights_manager_name_input($_POST) + rights_manager_config() : rights_manager_config(); // keep the input after an error
$sample  = (int) $str($_REQUEST['resource'] ?? '') ?: rights_manager_name_sample();
$checked = function ($k) use ($config) { return $config[$k] ? ' checked' : ''; };
$options = function ($k, array $list) use ($config, $h) {
    foreach ($list as $v => $label) {
        echo '<option value="' . $h($v) . '"' . ((string) $v === (string) $config[$k] ? ' selected' : '') . '>' . $h($label) . '</option>';
    }
};
?>
<p>Adds rights information to the name of a file when it is downloaded, one by one or in a collection. The file in ResourceSpace keeps its name.</p>
<form method="post" action="<?php echo $h($self); ?>" id="rm-names"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="names">
    <p><label><input type="checkbox" name="name_on" value="1"<?php echo $checked('name_on'); ?>> <b>Add rights information to file names</b></label></p>
    <label class="rm-field">Pattern <input type="text" name="name_template" id="rm-template" maxlength="300" spellcheck="false" autocomplete="off" value="<?php echo $h($config['name_template']); ?>"></label>
    <p><small>Click a placeholder below to insert it. A part in [square brackets] is left out when its placeholder is empty: <code>[_until-%until]</code> appears only when there is an end date.</small></p>
    <div class="rm-box">
        <p class="rm-row"><label>Example: resource <input type="number" name="resource" min="1" value="<?php echo $sample ?: ''; ?>"></label></p>
        <table class="rm-table">
            <tr><td>Now</td><td class="rm-wrap" id="rm-name-before"></td></tr>
            <tr><td>New name</td><td class="rm-wrap"><b id="rm-name-after" aria-live="polite"></b></td></tr>
            <tr><td>In external shares</td><td class="rm-wrap" id="rm-name-external"></td></tr>
        </table>
    </div>
    <table class="rm-table rm-list">
        <thead><tr><th>Placeholder</th><th>Meaning</th><th>In the example</th></tr></thead>
        <tbody><?php foreach (rights_manager_placeholders() as $k => $text) { ?>
            <tr><td><button type="button" class="rm-insert" data-text="<?php echo $k === 'name' || $k === 'resource' || $k === 'status' ? '%' . $k : '[_%' . $k . ']'; ?>">%<?php echo $k; ?></button></td><td><?php echo $h($text); ?></td><td class="rm-wrap" data-value="<?php echo $k; ?>"></td></tr>
        <?php } ?></tbody>
    </table>
    <div class="rm-box rm-options">
        <label>Dates <select name="name_date"><?php $options('name_date', rights_manager_date_formats()); ?></select></label>
        <label>Text for "no end date" <input type="text" name="name_never" maxlength="40" value="<?php echo $h($config['name_never']); ?>" placeholder="empty = leave out"></label>
        <label>Names of people <select name="name_people"><?php $options('name_people', array('full' => 'Anna Kowalska', 'first' => 'Anna', 'initials' => 'AK')); ?></select></label>
        <label>At most <input type="number" name="name_max" min="1" max="10" value="<?php echo (int) $config['name_max']; ?>"> names or records, then "+2 more"</label>
        <label>Spaces <select name="name_space"><?php $options('name_space', array('-' => 'replace by -', '_' => 'replace by _', '' => 'keep')); ?></select></label>
        <label><input type="checkbox" name="name_ascii" value="1"<?php echo $checked('name_ascii'); ?>> Without accents (&#322; &rarr; l, &eacute; &rarr; e)</label>
        <label><input type="checkbox" name="name_confirmed" value="1"<?php echo $checked('name_confirmed'); ?>> Only people whose face match was confirmed</label>
        <label><input type="checkbox" name="name_external" value="1"<?php echo $checked('name_external'); ?>> Names of people also in external shares</label>
    </div>
    <p>Names of people in a file name are personal data: everybody who gets the file can read them.</p>
    <p><button type="submit" name="action" value="names">Save</button></p>
</form>
