<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/ClassLoader.php';
\VanillaTrees\ClassLoader::register();


use Random\Engine\Mt19937;
use Random\Randomizer;
use VanillaTrees\CoherentShapeGenerator;

require_once \VanillaTrees\ClassLoader::file('CoherentShapeGenerator');
$count = (int) ($argv[1] ?? 4096);
if($count < 1){ throw new InvalidArgumentException('Positive sample count required'); }
$trunk = new ReflectionMethod(CoherentShapeGenerator::class, 'megaJungleTrunk');
for($seed = 0; $seed < $count; ++$seed){
    [$cells, $tips] = $trunk->invoke(null, new Randomizer(new Mt19937($seed)));
    $wood = [];
    foreach($cells as [$x, $y, $z]){ $wood[] = [$x, $y, $z]; }
    echo json_encode(['wood' => $wood, 'tips' => $tips], JSON_THROW_ON_ERROR), "\n";
}
