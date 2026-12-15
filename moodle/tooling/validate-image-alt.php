<?php
/** Standalone checks for the image alt-text helpers; no Moodle, database or network. */
require __DIR__ . '/lib/image-alt.php';
function eq($a,$b,$m){ if($a!==$b){ echo "FAIL $m\n"; var_export($a); echo "\n"; exit(1);} }
$h = '<h3>Merkle trees</h3><p>See below.</p><img src="@@PLUGINFILE@@/merkle%20tree.png" width="400"><p>x</p><img alt="" src="d.png"><img src=\'x.png\' alt="x.png"><img alt="Bitcoin block" src="b.png">';
$i = w3t_alt_images($h);
eq(count($i),4,'count'); eq($i[0]['alt'],null,'missing'); eq($i[0]['src'],'@@PLUGINFILE@@/merkle%20tree.png','src');
eq($i[0]['context'],'Merkle treesSee below.','ctx'); eq($i[1]['alt'],'','decorative'); eq($i[2]['alt'],null,'filename alt'); eq($i[3]['alt'],'Bitcoin block','alt');
$o = w3t_alt_insert($h,[0=>'Merkle tree: "hashes" & root',2=>'']);
eq($o,'<h3>Merkle trees</h3><p>See below.</p><img alt="Merkle tree: &quot;hashes&quot; &amp; root" src="@@PLUGINFILE@@/merkle%20tree.png" width="400"><p>x</p><img alt="" src="d.png"><img alt="" src=\'x.png\'><img alt="Bitcoin block" src="b.png">','insert');
$j = w3t_alt_images($o); eq($j[0]['alt'],'Merkle tree: "hashes" & root','roundtrip'); eq($j[2]['alt'],'','roundtrip2');
eq(w3t_alt_insert($h,[]),$h,'noop'); eq(w3t_alt_images('<p>none</p>'),[],'none');
echo "Image alt-text checks passed\n";
