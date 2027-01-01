<?php

declare(strict_types=1);

$directory = __DIR__;
$phar = new Phar($argv[1]);
$phar->startBuffering();
$phar->addFile($directory . '/plugin.yml', 'plugin.yml');
$phar->addFile($directory . '/Probe.php', 'src/VanillaTreesParticleProbe/Probe.php');
$phar->setStub('<?php __HALT_COMPILER();');
$phar->stopBuffering();
