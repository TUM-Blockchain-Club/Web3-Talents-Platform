<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
if ($CFG->dbname !== 'reviewtest' || empty($CFG->noemailever) || getenv('W3T_SECURITY_TEST') !== '1') {
    throw new RuntimeException('Requires isolated reviewtest');
}
$mentors = []; $availability = [];
foreach ([['Zoe', 'available'], ['Amy', 'available'], ['Bea', 'tentative'], ['Cal', 'unavailable'], ['<script>', 'available'], ['Silent', null]] as $i => [$name, $status]) {
    $mentors[$i + 1] = (object)['id' => $i + 1, 'firstname' => $name, 'lastname' => 'Mentor',
        'firstnamephonetic' => '', 'lastnamephonetic' => '', 'middlename' => '', 'alternatename' => ''];
    if ($status) { $availability[$i + 1] = (object)['availability' => $status]; }
}
$html = \local_web3talents\output\availability_responses::render($mentors, $availability);
if (!(strpos($html, 'Available (3)') < strpos($html, 'Unavailable (1)')
        && strpos($html, 'Unavailable (1)') < strpos($html, 'Tentative (1)')
        && strpos($html, 'Amy Mentor') < strpos($html, 'Zoe Mentor'))
        || str_contains($html, '<script>') || !str_contains($html, '&lt;script&gt;') || str_contains($html, 'Silent')) {
    throw new RuntimeException('Response grouping failed');
}
echo "PASS: Available, Unavailable, Tentative groups, counts, alphabetical names, HTML escaping, and no fabricated responses.\n";
