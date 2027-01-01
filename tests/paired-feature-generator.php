<?php

declare(strict_types=1);

use VanillaTrees\FeatureShapeGenerator;
use VanillaTrees\NativeTreeGenerator;
use VanillaTrees\PaleOakDecorations;
use VanillaTrees\TreeShapeGenerator;

$root = dirname(__DIR__);
spl_autoload_register(static function(string $class) use($root) : void{
    $prefix = 'VanillaTrees\\';
    if(str_starts_with($class, $prefix)){
        require_once "$root/src/VanillaTrees/" . substr($class, strlen($prefix)) . '.php';
    }
});
$trees = new TreeShapeGenerator(file_get_contents("$root/resources/native-tree-model.json.gz"),
    file_get_contents("$root/resources/native-coherent-model.json.gz"));
$features = new FeatureShapeGenerator(file_get_contents("$root/resources/native-feature-model.json.gz"),
    file_get_contents("$root/resources/native-world-feature-model.json.gz"));
$generator = new NativeTreeGenerator($trees, $features, static function(string $message) : void{});
while(($line = fgets(STDIN)) !== false){
    $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    [$species, $width] = $row['variant'];
    // The world-generation API has one azalea tree feature for both saplings.
    $species = $species === 'flowering_azalea' ? 'azalea' : $species;
    [$x, $y, $z] = $row['plot'];
    $seed = TreeShapeGenerator::seedAt($row['world_seed'], $x, $y, $z, "$species:$width:");
    $shape = $generator->generateShape($species, $width, $seed, $y);
    if($species === 'pale_oak'){ $shape = PaleOakDecorations::apply($shape, $seed); }
    echo json_encode(['seed'=>$seed, 'shape'=>$shape], JSON_THROW_ON_ERROR), "\n";
}
