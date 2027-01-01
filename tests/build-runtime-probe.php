<?php
declare(strict_types=1);
$dir = __DIR__ . '/runtime-probe';
$phar = new Phar($argv[1]);
$phar->startBuffering();
$phar->addFile("$dir/plugin.yml", 'plugin.yml');
$phar->addFile("$dir/Probe.php", 'src/VanillaTreesRuntimeProbe/Probe.php');
$phar->setStub('<?php __HALT_COMPILER();');
$phar->stopBuffering();
