<?php

declare(strict_types=1);

$target = $argv[1] ?? throw new InvalidArgumentException('Provide a new PHAR path');
$phar = new Phar($target);
$phar->addFile(__DIR__ . '/plugin.yml', 'plugin.yml');
foreach(['Probe.php', 'NetworkProbeTask.php'] as $file){
    $phar->addFile(__DIR__ . '/' . $file, 'src/VanillaTreesNetworkProbe/' . $file);
}
$phar->setStub('<?php __HALT_COMPILER();');
