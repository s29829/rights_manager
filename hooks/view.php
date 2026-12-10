<?php
// Panel "Rights" on the resource page. Everybody who is signed in sees the status; names and consents
// only people who may edit the resource or manage consents / licences.
function HookRights_managerViewCustompanels()
{
    global $ref, $k, $baseurl_short;
    require_once dirname(__FILE__, 2) . '/include/ui.php';
    require_once dirname(__FILE__, 2) . '/include/protect.php';
    if ((int) $ref <= 0 || !rights_manager_ready()) {
        return false;
    }
    // Text for assets/download.js, also in external shares
    $found = rights_manager_protect('download', array((int) $ref));
    $mode  = $found['block'] ? 'block' : ($found['warn'] ? 'warn' : '');
    $text  = $mode !== '' ? rights_manager_protect_text('download', $mode, $found[$mode]) : '';
    if ($mode !== '') {
        echo '<div hidden data-rm-download="' . $mode . '" data-rm-text="' . rights_manager_h($text) . '"></div>';
    }
    if ((string) $k !== '') {
        return false;
    }
    $ref = (int) $ref;
    $now = rights_manager_calculate(array($ref))[$ref] ?? null; // calculated now, not the stored status
    if (!$now) {
        return false;
    }
    $h       = 'rights_manager_h';
    $url     = get_plugin_path('rights_manager', true);
    $details = checkperm('a') || checkperm('cm') || checkperm('lm') || get_edit_access($ref);
    $reasons = rights_manager_reasons();
    $src     = rights_manager_sources();
    ?>
    <link rel="stylesheet" href="<?php echo $h($url . '/assets/rights.css?v=' . filemtime(dirname(__FILE__, 2) . '/assets/rights.css')); ?>">
    <div class="RecordBox">
        <div class="RecordPanel rm-panel">
            <div class="Title">Rights</div>
            <p><?php echo rights_manager_badge($now[0]); ?>
                <?php echo $h(implode(', ', array_map(function ($r) use ($reasons) { return $reasons[$r]; }, $now[1])) ?: rights_manager_statuses()[$now[0]][1]); ?></p>
            <?php if ($mode !== '') { ?><p><b><?php echo $h($text); ?></b></p><?php } ?>
            <?php
            if ($details && $src['faces'] && !checkperm('faces-v')) {
                $faces  = ps_query('SELECT f.ref, f.resource, f.bbox, f.node, n.name, c.resource AS confirmed FROM resource_face f LEFT JOIN node n ON n.ref = f.node
                    LEFT JOIN rights_manager_confirm c ON c.resource = f.resource AND c.node = f.node AND c.box = UNHEX(MD5(f.bbox)) WHERE f.resource = ? ORDER BY f.ref', array('i', $ref));
                $applies = rights_manager_person_lookup(array($ref)); // consents that count in this resource
                $gone   = rights_manager_withdrawals('person');
                if ($faces) { ?>
                    <table class="rm-table">
                        <tr><th>Face</th><th>Person</th><th>Consent</th></tr>
                        <?php foreach ($faces as $f) {
                            $node = (int) $f['node'];
                            $has  = $node > 0 ? $applies($ref, $node) : array(); ?>
                            <tr>
                                <td><?php echo rights_manager_face($f, 48); ?></td>
                                <td><?php echo $node > 0 ? $h(rights_manager_tr($f['name'] ?? ('#' . $node))) : '<i>Unknown</i>'; ?><?php echo $node > 0 && $f['confirmed'] === null ? '<br><small>match not confirmed</small>' : ''; ?></td>
                                <td><?php
                                if (isset($gone[$node])) {
                                    echo '<div><b>' . $h('Withdrawn ' . $gone[$node]['date']) . '</b></div>';
                                }
                                foreach ($has as $c) {
                                    echo '<div>' . $h('#' . $c['ref'] . ' ' . $c['name']) . ' ' . rights_manager_validity_html($c['expires']) . '</div>';
                                }
                                if (!$has) {
                                    echo '-';
                                } ?></td>
                            </tr>
                        <?php } ?>
                    </table>
                <?php }
            }
            if ($details) {
                $mark = ps_query('SELECT reason FROM rights_manager_exempt WHERE resource = ?', array('i', $ref));
                if ($mark) { ?><p>No consent required: <?php echo $h($mark[0]['reason']); ?></p><?php }
            }
            if (checkperm('a')) { ?>
                <p><a href="<?php echo $h($url . '/pages/setup.php?tab=resources&resource=' . $ref); ?>">Open in Rights Manager</a></p>
            <?php } ?>
        </div>
    </div>
    <?php
    return false; // allow further custom panels
}
