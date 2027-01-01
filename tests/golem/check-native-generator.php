<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use VanillaTrees\TreeShapeGenerator;

return static function($agent, array $params) : Generator{
    $server = $agent->getServer();
    $world = $server->getWorldManager()->getDefaultWorld() ?? throw new RuntimeException('No world');
    $plugin = $server->getPluginManager()->getPlugin('VanillaTrees') ?? throw new RuntimeException('No plugin');
    $grower = (new ReflectionProperty($plugin, 'grower'))->getValue($plugin);
    $stream = $plugin->getResource('models/native-tree-model.json.gz') ?? throw new RuntimeException('No model');
    try{ $shapes = new TreeShapeGenerator(stream_get_contents($stream)); }finally{ fclose($stream); }
    for($cx = 15; $cx <= 17; ++$cx){
        for($cz = 15; $cz <= 17; ++$cz){
            if($world->loadChunk($cx, $cz) === null){ throw new RuntimeException('Generate test chunks first'); }
        }
    }
    for($x = 246; $x <= 282; ++$x){
        for($z = 246; $z <= 282; ++$z){
            for($y = 200; $y <= 250; ++$y){
                if($world->getBlockAt($x, $y, $z)->getTypeId() !== VanillaBlocks::AIR()->getTypeId()){
                    $world->setBlockAt($x, $y, $z, VanillaBlocks::AIR(), false);
                }
            }
            $world->setBlockAt($x, 199, $z, VanillaBlocks::GRASS(), false);
        }
    }
    $variants = [['oak',1],['spruce',1],['spruce',2],['birch',1],['jungle',1],['jungle',2],
        ['acacia',1],['dark_oak',2],['cherry',1],['pale_oak',2],['poplar',1],['mangrove',1],['azalea',1]];
    $checked = 0;
    foreach($variants as [$species, $width]){
        $name = $species === 'mangrove' ? 'mangrove_propagule' : $species . '_sapling';
        $sapling = match($species){
            'oak' => VanillaBlocks::OAK_SAPLING(),
            'azalea' => VanillaBlocks::AZALEA(),
            default => StringToItemParser::getInstance()->parse($name)?->getBlock()
                ?? throw new RuntimeException("Missing $name")
        };
        for($dx = 0; $dx < $width; ++$dx){
            for($dz = 0; $dz < $width; ++$dz){ $world->setBlockAt(264 + $dx, 200, 264 + $dz, clone $sapling, false); }
        }
        for($seed = 0; $seed < 3; ++$seed){
            $shape = $shapes->generate($species, $width, $seed);
            $tree = $grower->generate($world->getBlockAt(264, 200, 264), $species, $seed);
            if($tree === null){ throw new RuntimeException("Generation failed for $species/$width/$seed"); }
            $blocks = [];
            foreach($tree->getBlocks() as [$x, $y, $z, $block]){ $blocks["$x:$y:$z"] = $block; }
            foreach($shape as [$dx, $dy, $dz, $kind]){
                if($kind !== 'l'){ continue; }
                $key = (264 + $dx) . ':' . (200 + $dy) . ':' . (264 + $dz);
                $block = $blocks[$key] ?? throw new RuntimeException("Missing wood $species at $key");
                $actual = GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getName();
                $expected = 'minecraft:' . ($species === 'azalea' ? 'oak' : $species) . '_log';
                if($actual !== $expected){ throw new RuntimeException("Wrong wood $actual for $species"); }
            }
            if($seed === 0){
                foreach($shape as [$dx, $dy, $dz, $kind]){
                    if($kind !== 'l' || $dy < 1){ continue; }
                    $world->setBlockAt(264 + $dx, 200 + $dy, 264 + $dz, VanillaBlocks::WATER(), false);
                    if($grower->generate($world->getBlockAt(264, 200, 264), $species, $seed) !== null){
                        throw new RuntimeException("Wood replaced water for $species");
                    }
                    $world->setBlockAt(264 + $dx, 200 + $dy, 264 + $dz, VanillaBlocks::AIR(), false);
                    break;
                }
            }
            ++$checked;
        }
        for($dx = 0; $dx < $width; ++$dx){
            for($dz = 0; $dz < $width; ++$dz){ $world->setBlockAt(264 + $dx, 200, 264 + $dz, VanillaBlocks::AIR(), false); }
        }
        yield $agent->clock()->wait(1);
    }
    return ['variants' => count($variants), 'seeded_transactions' => $checked, 'water_collision' => 'passed'];
};
