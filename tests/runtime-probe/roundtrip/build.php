<?php
declare(strict_types=1);
$path = $argv[1] ?? throw new InvalidArgumentException('Provide a new PHAR path');
if(file_exists($path)){ throw new RuntimeException('Refusing to overwrite an existing PHAR'); }
$p = new Phar($path);
$p->addFromString('plugin.yml', "name: VTRoundTrip\nmain: VTRoundTrip\\Main\nversion: 1.0.0\napi: 5.53.0\ndepend: [VanillaTrees]\n");
$p->addFile(__DIR__ . '/Main.php', 'src/VTRoundTrip/Main.php');
$p->setStub('<?php __HALT_COMPILER();');
