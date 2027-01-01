<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use pocketmine\math\Axis;
use VanillaTrees\FancyOakTreeGenerator;
use VanillaTrees\OakTreeGenerator;

return static function($agent, array $params) : Generator{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    $plugin = $agent->getServer()->getPluginManager()->getPlugin('VanillaTrees');
    if($world === null || $plugin === null){
        throw new RuntimeException('Test world or plugin unavailable');
    }
    for($cx = 15; $cx <= 17; ++$cx){
        for($cz = 15; $cz <= 17; ++$cz){
            if($world->loadChunk($cx, $cz) === null){
                throw new RuntimeException('Generate surrounding test chunks first');
            }
        }
    }
    $old = $world->getBlockAt(264, 200, 264);
    $world->setBlockAt(264, 199, 264, VanillaBlocks::GRASS(), false);
    $world->setBlockAt(264, 200, 264, VanillaBlocks::OAK_SAPLING(), false);
    $sapling = $world->getBlockAt(264, 200, 264);
    $resource = $plugin->getResource('tables/helix-sine-table.bin');
    if($resource === null){
        throw new RuntimeException('Missing sine table');
    }
    try{
        $table = stream_get_contents($resource);
    }finally{
        fclose($resource);
    }
    if($table === false){
        throw new RuntimeException('Cannot read sine table');
    }
    $fancy = new FancyOakTreeGenerator($table);
    $dir = $plugin->getDataFolder();
    if(!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)){
        throw new RuntimeException('Cannot create test output directory');
    }
    $path = $dir . 'structure-samples.jsonl';
    $file = fopen($path, 'wb');
    if($file === false){
        throw new RuntimeException('Cannot open test output');
    }
    try{
        foreach(['simple', 'fancy'] as $mode){
            for($seed = 0; $seed < 3000; ++$seed){
                $tree = $mode === 'simple'
                    ? OakTreeGenerator::generate($sapling, $seed)
                    : $fancy->generate($sapling, $seed);
                if($tree === null){
                    throw new RuntimeException("No $mode tree for seed $seed");
                }
                $parts = [];
                foreach($tree->getBlocks() as [$x, $y, $z, $block]){
                    if($block->hasSameTypeId(VanillaBlocks::OAK_LEAVES())){
                        $kind = 'l';
                    }elseif($block->hasSameTypeId(VanillaBlocks::OAK_LOG())){
                        $kind = match($block->getAxis()){
                            Axis::X => 'x', Axis::Y => 'y', Axis::Z => 'z',
                            default => throw new RuntimeException('Unexpected log axis')
                        };
                    }else{
                        continue;
                    }
                    $dx = $x - 264;
                    $dy = $y - 200;
                    $dz = $z - 264;
                    if(abs($dx) > 10 || abs($dz) > 10 || $dy < 0 || $dy >= 24){
                        throw new RuntimeException('Tree exceeds sample bounds');
                    }
                    $index = ($dy * 21 + $dz + 10) * 21 + $dx + 10;
                    $parts[] = base_convert((string) $index, 10, 36) . $kind;
                }
                $line = json_encode(['mode' => $mode, 'seed' => $seed, 'voxels' => implode('.', $parts)], JSON_THROW_ON_ERROR);
                if(fwrite($file, $line . "\n") === false){
                    throw new RuntimeException('Cannot write test output');
                }
                if($seed % 10 === 9){
                    yield $agent->clock()->wait(1);
                }
            }
        }
    }finally{
        fclose($file);
        $world->setBlockAt(264, 200, 264, $old, false);
    }
    return ['path' => $path, 'simple' => 3000, 'fancy' => 3000];
};
