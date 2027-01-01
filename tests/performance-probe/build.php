<?php

declare(strict_types=1);

$target = $argv[1] ?? throw new InvalidArgumentException('Provide a new PHAR path');
$phar = new Phar($target);
$phar->addFile(__DIR__ . '/plugin.yml','plugin.yml');
$phar->addFile(__DIR__ . '/Probe.php','src/VanillaTreesPerformanceProbe/Probe.php');
$phar->setStub('<?php __HALT_COMPILER();');
