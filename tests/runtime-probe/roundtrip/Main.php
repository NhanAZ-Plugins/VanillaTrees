<?php

declare(strict_types=1);

namespace VTRoundTrip;

use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use RuntimeException;
use Throwable;

/** Destructive test of immediate transaction persistence in a disposable world. */
final class Main extends PluginBase{
    private const VARIANTS = [
        ['oak',1], ['spruce',1], ['spruce',2], ['birch',1], ['jungle',1], ['jungle',2],
        ['acacia',1], ['dark_oak',2], ['cherry',1], ['pale_oak',2], ['poplar',1],
        ['mangrove',1], ['azalea',1], ['flowering_azalea',1]
    ];

    protected function onEnable() : void{
        $server = $this->getServer();
        $path = realpath($server->getDataPath());
        if(!$path || $server->getIp() !== '127.0.0.1' || getenv('VT_DISPOSABLE_ROOT') !== $path ||
            !is_file($path . '/.vt-roundtrip') || !str_starts_with(basename($path), 'vt-roundtrip-')){
            throw new RuntimeException('Use run.ps1 in an isolated copy only');
        }
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use($server, $path) : void{
            try{
                $out = fopen($path . '/generated.jsonl', 'xb');
                if($out === false){ throw new RuntimeException('Cannot create export'); }
                try{
                    $report = $this->probe($out, is_file($path . '/.full') ? 128 : 4);
                }finally{ fclose($out); }
                $report['server'] = $server->getName() . ' ' . $server->getPocketMineVersion();
                $report['plugin_sha256'] = hash_file('sha256', $path . '/plugins/VanillaTrees.phar');
                $report['export_sha256'] = hash_file('sha256', $path . '/generated.jsonl');
                file_put_contents($path . '/report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
                $this->getLogger()->info('VTROUNDTRIP ' . ($report['passed'] === $report['planned'] ? 'PASS' : 'FAIL'));
            }catch(Throwable $e){
                $this->getLogger()->error('VTROUNDTRIP ERROR ' . $e->getMessage());
            }finally{ $server->shutdown(); }
        }), 100);
    }

    private static function state(Block $block) : array{
        $data = GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId());
        $states = [];
        foreach($data->getStates() as $key => $tag){ $states[$key] = [$tag::class, $tag->getValue()]; }
        ksort($states);
        return [$data->getName(), $states];
    }

    /** Convert world readback to the existing structure evaluator's vocabulary. */
    private static function token(array $state) : ?array{
        [$name, $tags] = $state;
        $name = str_replace('minecraft:', '', $name);
        if($name === 'air'){ return null; }
        if(str_ends_with($name, '_log')){ return ['l', $tags['pillar_axis'][1] ?? 'y']; }
        if($name === 'vine'){ return ['v', (string) ($tags['vine_direction_bits'][1] ?? 0)]; }
        $kind = match($name){
            'azalea_leaves' => 'a', 'azalea_leaves_flowered' => 'b',
            'red_poplar_leaves' => 'c', 'orange_poplar_leaves' => 'o', 'yellow_poplar_leaves' => 'y',
            'mangrove_roots' => 'r', 'muddy_mangrove_roots' => 'm',
            'dirt_with_roots', 'rooted_dirt' => 'd', 'hanging_roots' => 'h',
            'pink_petals' => 'p', 'moss_carpet' => 'g', 'mangrove_propagule' => 's',
            default => str_ends_with($name, '_leaves') ? 'f' : throw new RuntimeException("Unmapped block $name")
        };
        return [$kind, '_'];
    }

    private function probe($out, int $count) : array{
        $seeds = range(0, $count - 1);
        $world = $this->getServer()->getWorldManager()->getDefaultWorld();
        $grower = $this->getServer()->getPluginManager()->getPlugin('VanillaTrees')->getTreeGrower();
        for($cx = 15; $cx <= 17; ++$cx) for($cz = 15; $cz <= 17; ++$cz){
            if($world->loadChunk($cx, $cz) === null){ throw new RuntimeException('Missing chunk in test world'); }
        }
        $report = [
            'method' => 'Immediate world readback of every intended transaction block name and typed state. No tick delay, reload, growth timing or BDS comparison.',
            'origin' => [264,100,264], 'seeds' => $seeds, 'planned' => $count * count(self::VARIANTS),
            'passed' => 0, 'compared_blocks' => 0, 'mismatched_blocks' => 0, 'variants' => [], 'errors' => []
        ];
        // All attempts run inside one callback. Restore every touched cell before the next attempt.
        $base = static fn(int $y) => $y < 99 ? VanillaBlocks::DIRT() : ($y === 99 ? VanillaBlocks::GRASS() : VanillaBlocks::AIR());
        for($x = 246; $x <= 282; ++$x) for($z = 246; $z <= 282; ++$z) for($y = 92; $y <= 151; ++$y){
            $world->setBlockAt($x, $y, $z, $base($y), false);
        }
        foreach(self::VARIANTS as [$species, $width]){
            $name = match($species){
                'azalea', 'flowering_azalea' => $species,
                'mangrove' => 'mangrove_propagule',
                default => $species . '_sapling'
            };
            $key = "$species:$width";
            $counts = ['planned' => $count, 'applied' => 0, 'passed' => 0, 'compared_blocks' => 0, 'mismatched_blocks' => 0];
            foreach($seeds as $seed){
                $reset = [];
                try{
                    $sapling = StringToItemParser::getInstance()->parse($name)?->getBlock() ?? throw new RuntimeException('Unknown sapling');
                    for($x = 264; $x < 264 + $width; ++$x) for($z = 264; $z < 264 + $width; ++$z){
                        $reset["$x:100:$z"] = [$x,100,$z];
                        $world->setBlockAt($x, 100, $z, clone $sapling, false);
                    }
                    $tx = $grower->generate($world->getBlockAt(264,100,264), $species, $seed) ?? throw new RuntimeException('Null transaction');
                    $expected = [];
                    foreach($tx->getBlocks() as [$x, $y, $z, $block]){
                        if(abs($x-264) > 18 || abs($z-264) > 18 || $y < 92 || $y > 151){ throw new RuntimeException('Out of plot'); }
                        $reset["$x:$y:$z"] = [$x,$y,$z];
                        $expected[] = [$x,$y,$z,self::state($block)];
                    }
                    if(!$expected || !$tx->apply()){ throw new RuntimeException('Rejected or empty transaction'); }
                    ++$counts['applied'];
                    $first = null;
                    $shape = [];
                    foreach($expected as [$x, $y, $z, $intended]){
                        $actual = self::state($world->getBlockAt($x, $y, $z));
                        $token = self::token($actual);
                        if($token !== null){ $shape[] = [$x-264, $y-100, $z-264, ...$token]; }
                        ++$counts['compared_blocks'];
                        if($actual !== $intended){
                            ++$counts['mismatched_blocks'];
                            $first ??= [$x,$y,$z,$intended,$actual];
                        }
                    }
                    if($first !== null){ throw new RuntimeException('First mismatch ' . json_encode($first, JSON_THROW_ON_ERROR)); }
                    $record = json_encode(['variant'=>[$species,$width], 'seed'=>$seed, 'shape'=>$shape], JSON_THROW_ON_ERROR) . "\n";
                    if(!$shape || fwrite($out, $record) !== strlen($record)){ throw new RuntimeException('Incomplete export'); }
                    ++$counts['passed'];
                }catch(Throwable $e){
                    $report['errors'][] = ['variant'=>$key, 'seed'=>$seed, 'error'=>$e->getMessage()];
                }finally{
                    foreach($reset as [$x,$y,$z]){ $world->setBlockAt($x,$y,$z,$base($y),false); }
                }
            }
            $report['variants'][$key] = $counts;
            foreach(['passed', 'compared_blocks', 'mismatched_blocks'] as $field){ $report[$field] += $counts[$field]; }
        }
        return $report;
    }
}
