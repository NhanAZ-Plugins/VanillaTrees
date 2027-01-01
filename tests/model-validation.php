<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/VanillaTrees/Generation/Shape/ModelData.php';
require_once __DIR__ . '/../src/VanillaTrees/Integration/HelixEngine.php';

use VanillaTrees\ModelData;
use VanillaTrees\HelixEngine;

$rejects = static function(callable $call) : void{
    try{ $call(); }catch(RuntimeException|JsonException){ return; }
    throw new RuntimeException('Invalid input was accepted');
};

$rejects(static fn() => @ModelData::tree('invalid gzip'));
$rejects(static fn() => ModelData::features(gzencode('{"schema":1,"templates":{"oak":[[[0,0]]]},"superBirchHeights":[]}')));
$rejects(static fn() => ModelData::fungi(gzencode('{"schema":1,"templates":{"fungus":[[[0,0,0,"stem",{"axis":null}]]]}}')));
$model = ModelData::fungi(gzencode('{"schema":1,"templates":{"fungus":[[[0,0,0,"stem",{"axis":"y"}]]]}}'));
if($model['templates']['fungus'][0][0][4]['axis'] !== 'y'){ throw new RuntimeException('Valid model rejected'); }

$decode = new ReflectionMethod(HelixEngine::class, 'decodeResponse');
$response = $decode->invoke(null, '{"ok":true,"blocks":[{"x":1,"y":2,"z":3,"name":"minecraft:stone","props":{"axis":"y"}}]}');
if($response['blocks'][0]['waterlogged'] !== false || $response['blocks'][0]['props']['axis'] !== 'y'){
    throw new RuntimeException('Invalid decoded block');
}
$rejects(static fn() => $decode->invoke(null, '{"ok":true,"blocks":[{"x":1,"y":2,"z":3,"name":"stone","props":{"axis":null}}]}'));
$rejects(static fn() => $decode->invoke(null, '{"ok":"yes"}'));
echo "Model and protocol validation passed\n";
