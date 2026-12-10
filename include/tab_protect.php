<?php
// Rights Manager - page "Downloads and sharing" (included by pages/setup.php)
if (!isset($rules, $link, $h)) {
    exit;
}
$config = rights_manager_config();
$counts = rights_manager_counts();
$modes  = array('off' => 'Allow', 'warn' => 'Warn', 'block' => 'Block');
?>
<p>What happens when somebody downloads or shares a resource, by its rights status. The status is calculated at that moment. Cleared and Not required are always allowed.</p>
<form method="post" action="<?php echo $h($self); ?>"><?php generateFormToken('rights_manager'); ?><input type="hidden" name="tab" value="protect">
    <table class="rm-table">
        <thead><tr><th>Status</th><th class="rm-num">Resources now</th><th>Download</th><th>Sharing</th></tr></thead>
        <tbody>
        <?php foreach ($config['download'] as $status => $mode) { ?>
            <tr>
                <td><?php echo rights_manager_badge($status); ?> <small><?php echo $h(rights_manager_statuses()[$status][1]); ?></small></td>
                <td class="rm-num"><a href="<?php echo $link(array('tab' => 'resources', 'status' => $status)); ?>"><?php echo $counts[$status]; ?></a></td>
                <?php foreach (array('download' => 'Download', 'share' => 'Sharing') as $what => $title) { ?>
                    <td><select name="<?php echo $what . '[' . $status . ']'; ?>" aria-label="<?php echo $title . ': ' . $h(rights_manager_statuses()[$status][0]); ?>"><?php foreach ($modes as $v => $label) { ?>
                        <option value="<?php echo $v; ?>"<?php echo $config[$what][$status] === $v ? ' selected' : ''; ?>><?php echo $label; ?></option><?php } ?></select></td>
                <?php } ?>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    <ul>
        <li><b>Download, Warn:</b> a question on the resource page, a note in the form for collections.</li>
        <li><b>Download, Block:</b> refused by the server, also in external shares. Collections are downloaded without the blocked resources. Previews in the browser stay visible.</li>
        <li><b>Sharing, Block:</b> no new link, no change of a link and no e-mail for the resource, or for a collection that contains it. Existing shares stay; use Block for downloads to cover them.</li>
    </ul>
    <fieldset class="rm-field"><legend>User groups without these limits</legend>
        <?php foreach (get_usergroups() as $g) { ?>
            <label><input type="checkbox" name="free_groups[]" value="<?php echo (int) $g['ref']; ?>"<?php echo in_array((int) $g['ref'], $config['free_groups'], true) ? ' checked' : ''; ?>> <?php echo $h(rights_manager_tr($g['name'])); ?></label>
        <?php } ?>
        <br><small>Only for people who are signed in, never for visitors of an external share.</small>
    </fieldset>
    <p><button type="submit" name="action" value="protect">Save</button></p>
</form>
