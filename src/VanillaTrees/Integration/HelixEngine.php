<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\VanillaBlocks;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;
use RuntimeException;
use Throwable;

/** Runs the pinned Helix features against a bounded snapshot of loaded chunks. */
final class HelixEngine{
    /** @var resource|null */
    private $process = null;
    /** @var resource|null */
    private $input = null;
    /** @var resource|null */
    private $output = null;
    /** @var array<int,array{string,array<string,bool|int|string>}> */
    private array $states = [];
    /** @var array<string,Block> */
    private array $blocks = [];

    public function __construct(private string $dataDir, private \Closure $resource){}

    private function start() : void{
        $os = match(PHP_OS_FAMILY){
            'Windows' => 'windows', 'Linux' => 'linux', 'Darwin' => 'darwin',
            default => throw new RuntimeException('Unsupported operating system')
        };
        $arch = match(strtolower(php_uname('m'))){
            'amd64', 'x86_64', 'x64' => 'amd64',
            'aarch64', 'arm64' => 'arm64',
            default => throw new RuntimeException('Unsupported processor architecture')
        };
        $key = "$os-$arch";
        $manifest = json_decode($this->readResource('engine/sha256.json'), true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($manifest)){ throw new RuntimeException("Invalid engine manifest"); }
        $hash = $manifest[$key] ?? throw new RuntimeException("Missing engine hash for $key");
        if(!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)){
            throw new RuntimeException('Invalid engine hash');
        }
        if(!is_dir($this->dataDir) && !mkdir($this->dataDir, 0700, true) && !is_dir($this->dataDir)){
            throw new RuntimeException('Cannot create plugin data directory');
        }
        $path = $this->dataDir . DIRECTORY_SEPARATOR . "helix-$hash" . ($os === 'windows' ? '.exe' : '');
        if(!is_file($path) || hash_file('sha256', $path) !== $hash){
            $temp = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
            try{
                $compressed = $this->readResource("engine/$key.gz");
                $binary = gzdecode($compressed);
                if($binary === false || hash('sha256', $binary) !== $hash || file_put_contents($temp, $binary) === false){
                    throw new RuntimeException('Cannot extract verified Helix engine');
                }
                chmod($temp, 0700);
                if(is_file($path)){ unlink($path); }
                if(!rename($temp, $path)){ throw new RuntimeException('Cannot install Helix engine'); }
            }finally{
                if(is_file($temp)){ unlink($temp); }
            }
        }
        $pipes = [];
        $process = proc_open([$path], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'],
            2 => ['file', $this->dataDir . DIRECTORY_SEPARATOR . 'engine.log', 'a']
        ], $pipes, null, null, ['bypass_shell' => true]);
        if(!is_resource($process)){ throw new RuntimeException('Cannot start Helix engine'); }
        $this->process = $process;
        if(!isset($pipes[0], $pipes[1]) || !is_resource($pipes[0]) || !is_resource($pipes[1])){
            $this->close();
            throw new RuntimeException('Cannot open Helix engine pipes');
        }
        $this->input = $pipes[0];
        $this->output = $pipes[1];
    }

    private function readResource(string $name) : string{
        $stream = ($this->resource)($name);
        if(!is_resource($stream)){ throw new RuntimeException("Missing resource $name"); }
        try{
            $data = stream_get_contents($stream);
            return $data === false ? throw new RuntimeException("Cannot read $name") : $data;
        }finally{ fclose($stream); }
    }

    public function close() : void{
        if(is_resource($this->input)){ fclose($this->input); }
        if(is_resource($this->output)){ fclose($this->output); }
        if(is_resource($this->process)){ proc_terminate($this->process); proc_close($this->process); }
        $this->input = $this->output = $this->process = null;
    }

    /**
     * Validate the external engine's response before using it as block data.
     * @return array{ok:bool,error:?string,blocks:list<array{x:int,y:int,z:int,name:string,props:array<string,bool|int|string>,waterlogged:bool}>}
     */
    private static function decodeResponse(string $response) : array{
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($data) || !isset($data['ok']) || !is_bool($data['ok']) ||
            (isset($data['error']) && !is_string($data['error'])) ||
            (isset($data['blocks']) && !is_array($data['blocks']))){
            throw new RuntimeException('Invalid Helix engine response');
        }
        $blocks = [];
        foreach($data['blocks'] ?? [] as $cell){
            if(!is_array($cell) || !isset($cell['x'], $cell['y'], $cell['z'], $cell['name']) ||
                !is_int($cell['x']) || !is_int($cell['y']) || !is_int($cell['z']) || !is_string($cell['name']) ||
                (isset($cell['props']) && !is_array($cell['props'])) ||
                (isset($cell['waterlogged']) && !is_bool($cell['waterlogged']))){
                throw new RuntimeException('Invalid Helix block response');
            }
            $props = [];
            foreach($cell['props'] ?? [] as $key => $value){
                if(!is_string($key) || (!is_bool($value) && !is_int($value) && !is_string($value))){
                    throw new RuntimeException('Invalid Helix block property');
                }
                $props[$key] = $value;
            }
            $blocks[] = ['x'=>$cell['x'], 'y'=>$cell['y'], 'z'=>$cell['z'], 'name'=>$cell['name'],
                'props'=>$props, 'waterlogged'=>$cell['waterlogged'] ?? false];
        }
        return ['ok'=>$data['ok'], 'error'=>$data['error'] ?? null, 'blocks'=>$blocks];
    }

    /** @param array<array{int,int,int}> $removed Saplings treated as air during generation. */
    public function generate(World $world, string $feature, int $x, int $y, int $z, int $seed, array $removed) : ?BlockTransaction{
        if(!is_resource($this->process)){ $this->start(); }
        $input = $this->input;
        $output = $this->output;
        if(!is_resource($input) || !is_resource($output)){ throw new RuntimeException('Helix engine pipes are closed'); }
        $minY = max($world->getMinY(), $y - 12);
        $maxY = min($world->getMaxY() - 1, $y + 48);
        $skip = [];
        foreach($removed as [$rx, $ry, $rz]){ $skip["$rx:$ry:$rz"] = true; }
        $cells = $unloaded = [];
        $air = VanillaBlocks::AIR()->getStateId();
        for($cx = ($x - 32) >> 4; $cx <= (($x + 32) >> 4); ++$cx){
            for($cz = ($z - 32) >> 4; $cz <= (($z + 32) >> 4); ++$cz){
                $chunk = $world->getChunk($cx, $cz);
                if($chunk === null){ $unloaded[] = [$cx, $cz]; continue; }
                for($bx = max($x - 32, $cx * 16); $bx <= min($x + 32, $cx * 16 + 15); ++$bx){
                    for($bz = max($z - 32, $cz * 16); $bz <= min($z + 32, $cz * 16 + 15); ++$bz){
                        for($by = $minY; $by <= $maxY; ++$by){
                            $id = $chunk->getBlockStateId($bx & 15, $by, $bz & 15);
                            if($id === $air || isset($skip["$bx:$by:$bz"])){ continue; }
                            if(!isset($this->states[$id])){
                                try{
                                    $state = GlobalBlockStateHandlers::getSerializer()->serialize($id);
                                    $props = [];
                                    foreach($state->getStates() as $key => $tag){
                                        $value = $tag->getValue();
                                        if($tag instanceof ByteTag){ $value = (bool) $value; }
                                        if(!is_bool($value) && !is_int($value) && !is_string($value)){
                                            throw new RuntimeException('Unsupported block state');
                                        }
                                        $props[(string) $key] = $value;
                                    }
                                    $this->states[$id] = [$state->getName(), $props];
                                }catch(Throwable){ $this->states[$id] = ['minecraft:stone', []]; }
                            }
                            [$name, $props] = $this->states[$id];
                            $cells[] = ['x'=>$bx, 'y'=>$by, 'z'=>$bz, 'name'=>$name, 'props'=>(object) $props];
                        }
                    }
                }
            }
        }
        $line = json_encode(compact('feature', 'seed', 'x', 'y', 'z', 'cells', 'unloaded', 'minY', 'maxY'), JSON_THROW_ON_ERROR) . "\n";
        try{
            for($offset = 0, $length = strlen($line); $offset < $length; $offset += $written){
                $written = fwrite($input, substr($line, $offset, 65536));
                if($written === false || $written === 0){ throw new RuntimeException('Helix engine input closed'); }
            }
            $response = fgets($output);
            if($response === false){ throw new RuntimeException('Helix engine stopped unexpectedly'); }
            $result = self::decodeResponse($response);
        }catch(Throwable $e){ $this->close(); throw $e; }
        if(isset($result['error'])){ throw new RuntimeException($result['error']); }
        if(!$result['ok']){ return null; }
        $transaction = new BlockTransaction($world);
        foreach($result['blocks'] as $cell){
            // These optional decorations have no Axolotl-PM block implementation.
            if(in_array($cell['name'], ['minecraft:shelf_mushroom', 'minecraft:moss_carpet'], true)){ continue; }
            if($cell['waterlogged']){
                throw new RuntimeException('Axolotl-PM cannot preserve waterlogged blocks');
            }
            $props = $cell['props'];
            $cacheKey = $cell['name'] . ':' . json_encode($props, JSON_THROW_ON_ERROR);
            if(!isset($this->blocks[$cacheKey])){
                $tags = [];
                foreach($props as $key => $value){
                    $tags[$key] = match(true){
                        is_bool($value) => new ByteTag((int) $value),
                        is_int($value) => new IntTag($value),
                        is_string($value) => new StringTag($value)
                    };
                }
                $id = GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current($cell['name'], $tags));
                $this->blocks[$cacheKey] = RuntimeBlockStateRegistry::getInstance()->fromStateId($id);
            }
            $transaction->addBlockAt($cell['x'], $cell['y'], $cell['z'], clone $this->blocks[$cacheKey]);
        }
        return $transaction;
    }
}
