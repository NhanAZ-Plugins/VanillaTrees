<?php

declare(strict_types=1);

// Export independent generator batches for the supplemental acacia diagnostic.
if($argc !== 4){ throw new InvalidArgumentException('Provide source directory, resources directory and output path'); }
[, $source, $resources, $output] = $argv;
require_once "$source/CoherentShapeGenerator.php";
require_once "$source/TreeShapeGenerator.php";
$generator = new VanillaTrees\TreeShapeGenerator(file_get_contents("$resources/models/native-tree-model.json.gz"),
    file_get_contents("$resources/models/native-coherent-model.json.gz"));
$stream = fopen($output, 'wb');
if($stream === false){ throw new RuntimeException('Cannot open output'); }
for($seed = 0; $seed < 2048; ++$seed){
    fwrite($stream, json_encode(['seed'=>$seed, 'shape'=>$generator->generate('acacia', 1, $seed)],
        JSON_THROW_ON_ERROR) . "\n");
}
fclose($stream);
