<?php
// Rights Manager - page "People" (included by pages/setup.php)
if (!isset($rules, $link, $h)) {
    exit;
}
$show   = $str($_GET['show'] ?? '');
$q      = $str($_GET['q'] ?? '');
$has    = rights_manager_person_rules();
$today  = date('Y-m-d');
$soon   = date('Y-m-d', strtotime('+' . rights_manager_days() . ' days'));
$gone   = rights_manager_withdrawals('person');
$people = array_filter(rights_manager_people(), function ($p) use ($has, $show, $q, $today, $soon, $gone) {
    // a consent for one collection does not stand in for another: every place is looked at on its own
    $v = array_map(function ($recs) use ($today, $soon) { return rights_manager_validity(array_column($recs, 'expires'), $today, $soon); }, $has[$p['node']] ?? array()) ?: array('none');
    return ($q === '' || mb_stripos($p['name'], $q) !== false)
        && ($show === '' || ($show === 'withdrawn' ? isset($gone[$p['node']]) : ($show === 'limited' ? (bool) array_filter(array_keys($has[$p['node']] ?? array())) : in_array($show, $v, true))));
});
$per    = 50;
$total  = count($people);
$people = array_slice($people, ($page - 1) * $per, $per, true);
?>
<p>People named by the Faces plugin. Click a name to see the collections the person appears in. A consent applies to all resources of the person or only to the collections you choose, also to resources added later.
    <b>The closest consent counts:</b> a consent for a collection replaces the person's other consents there.
    Resources stay <b>Incomplete</b> until somebody has confirmed the face match (column To confirm) or a consent for everyone covers the collection.</p>
<?php
rights_manager_people_table($people, array(
    'hidden'   => array('tab' => 'people'), 'q' => $q, 'total' => $total, 'show' => $show, 'faces' => 'person', 'withdraw' => $withdraw,
    'options'  => array('' => 'All people', 'none' => 'Without consent', 'expired' => 'Consent expired', 'expiring' => 'Consent ends soon', 'valid' => 'Valid consent', 'limited' => 'Consent for single collections', 'withdrawn' => 'Withdrawn'),
    'extra'    => '<a href="' . $link(array('tab' => 'faces', 'show' => 'unknown')) . '">' . rights_manager_unknown_count() . ' unknown face(s)</a> ' . $csv(array('what' => 'people')),
));
$pager($total, $per, $page, array('tab' => 'people', 'show' => $show, 'q' => $q));
