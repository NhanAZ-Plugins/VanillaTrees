<?php

declare(strict_types=1);

namespace VanillaTreesNetworkProbe;

use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\Block;
use pocketmine\network\mcpe\convert\BlockTranslator;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\serializer\ChunkSerializer;
use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use Throwable;

final class NetworkProbeTask extends AsyncTask{
    public function __construct(private int $worker, private string $states, private string $expectedHash){}

    /** @param list<int> $ids */
    public static function chunkHash(array $ids, BlockTranslator $translator) : string{
        $hash = hash_init('sha256');
        foreach(array_chunk($ids, 4096) as $batch){
            $chunk = new SubChunk(Block::EMPTY_STATE_ID, [], new PalettedBlockArray(0));
            foreach($batch as $i=>$id){
                $chunk->setBlockStateId($i & 15, ($i >> 8) & 15, ($i >> 4) & 15, $id);
            }
            $stream = new ByteBufferWriter();
            ChunkSerializer::serializeSubChunk($chunk, $translator, $stream, false);
            hash_update($hash, $stream->getData());
        }
        return hash_final($hash);
    }

    public function onRun() : void{
        try{
            $states = json_decode($this->states, true, 512, JSON_THROW_ON_ERROR);
            $translator = TypeConverter::getInstance()->getBlockTranslator();
            $failures = [];
            foreach($states as $id=>[$name,$properties]){
                $data = $translator->internalIdToNetworkStateData($id);
                $actual = [];
                foreach($data->getStates() as $key=>$tag){ $actual[$key] = $tag->getValue(); }
                ksort($actual);
                if($data->getName() !== $name || $actual !== $properties){
                    $failures[] = [$id,$name,$data->getName()];
                }
            }
            $hash = self::chunkHash(array_keys($states), $translator);
            $this->setResult(json_encode(['states'=>count($states),'failures'=>$failures,
                'chunk_matches'=>$hash === $this->expectedHash], JSON_THROW_ON_ERROR));
        }catch(Throwable $e){
            $this->setResult(json_encode(['error'=>$e->getMessage()], JSON_THROW_ON_ERROR));
        }
    }

    public function onCompletion() : void{
        $plugin = Server::getInstance()->getPluginManager()->getPlugin('VanillaTreesNetworkProbe');
        if($plugin instanceof Probe){ $plugin->completed($this->worker, json_decode($this->getResult(), true, 512, JSON_THROW_ON_ERROR)); }
    }
}
