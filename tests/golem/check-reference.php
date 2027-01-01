<?php

declare(strict_types=1);

use pocketmine\block\VanillaBlocks;
use VanillaTrees\OakTreeGenerator;

return static function($agent, array $params) : array{
    $world = $agent->getServer()->getWorldManager()->getDefaultWorld();
    if($world === null){
        throw new RuntimeException('Test world unavailable');
    }
    $sapling = $world->getBlockAt(264, 200, 264);
    if(!$sapling->hasSameTypeId(VanillaBlocks::OAK_SAPLING())){
        throw new RuntimeException('Place the test oak sapling before checking the reference');
    }

    // Hashes from the pinned Helix trunk and canopy functions in a flat test world.
    $expected = [
        0 => '7a70b3dde8ab97cafd89b027ca09e76471d5905b7083fdca20a5a75cfa8053f0',
        1 => '04ded005cb9805010a4df06220d03734c9d237ea7328564696af46fa13824b65',
        2 => '515926f43f9d896c585f5862046bb595aa9b07cfaacd5f029fbc53a6417defb6',
        42 => '7a51ae3579af4fb98d65ffbbcb62c7a9bdc84e3b98482cd1e5839ff780d97187',
        5489 => 'a20e2257bfbb321d3222f892ef9afbe6f2e8634267077ba971e4dd84bd033798',
        4294967295 => '8f57909bb1ee5b570e2a1121feb77d34a149c4f4d92f027d425cb0979dad4737'
    ];
    foreach($expected as $seed => $hash){
        $tree = OakTreeGenerator::generate($sapling, $seed);
        if($tree === null){
            throw new RuntimeException("No tree generated for seed $seed");
        }
        $lines = [];
        foreach($tree->getBlocks() as [$x, $y, $z, $block]){
            $kind = match(true){
                $block->hasSameTypeId(VanillaBlocks::OAK_LOG()) => 1,
                $block->hasSameTypeId(VanillaBlocks::OAK_LEAVES()) => 2,
                $block->hasSameTypeId(VanillaBlocks::DIRT()) => 3,
                default => throw new RuntimeException('Unexpected generated block')
            };
            $lines[] = ($x - 264) . ',' . ($y - 200) . ',' . ($z - 264) . ',' . $kind;
        }
        sort($lines, SORT_STRING);
        if(hash('sha256', implode("\n", $lines)) !== $hash){
            throw new RuntimeException("Tree differs from Helix reference for seed $seed");
        }
    }
    return ['matchingSeeds' => count($expected)];
};
