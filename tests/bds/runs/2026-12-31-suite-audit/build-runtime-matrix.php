<?php
declare(strict_types=1);
$target=$argv[1] ?? throw new InvalidArgumentException('Provide a new PHAR path');
$p=new Phar($target);
$p->addFromString('plugin.yml', "name: VTMatrix\nmain: VTMatrix\\Main\nversion: 1.0.0\napi: 5.53.0\ndepend: [VanillaTrees]\n");
$p->addFile(__DIR__.'/runtime-matrix.php','src/VTMatrix/Main.php');
$p->addFile(__DIR__.'/report.json','resources/cases.json');
$p->setStub('<?php __HALT_COMPILER();');