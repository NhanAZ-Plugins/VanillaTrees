<?php

declare(strict_types=1);

namespace VanillaTreesNetworkProbe;

use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\plugin\PluginBase;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use RuntimeException;

final class Probe extends PluginBase{
    private int $remaining;
    private array $results = [];

    protected function onEnable() : void{
        $translator = TypeConverter::getInstance()->getBlockTranslator();
        $states = [];
        foreach(RuntimeBlockStateRegistry::getInstance()->getAllKnownStates() as $id=>$block){
            if(!str_starts_with(get_class($block), 'VanillaTrees\\')){ continue; }
            $data = $translator->internalIdToNetworkStateData($id);
            if($data->getName() !== GlobalBlockStateHandlers::getSerializer()->serialize($id)->getName()){
                throw new RuntimeException("Main thread cannot serialize block state $id");
            }
            $properties = [];
            foreach($data->getStates() as $name=>$tag){ $properties[$name] = $tag->getValue(); }
            ksort($properties);
            $states[$id] = [$data->getName(), $properties];
        }
        if($states === []){ throw new RuntimeException('No VanillaTrees block states found'); }
        $hash = NetworkProbeTask::chunkHash(array_keys($states), $translator);
        $pool = $this->getServer()->getAsyncPool();
        $this->remaining = min(3, $pool->getSize());
        for($worker=0; $worker<$this->remaining; ++$worker){
            $pool->submitTaskToWorker(new NetworkProbeTask($worker, json_encode($states, JSON_THROW_ON_ERROR), $hash), $worker);
        }
    }

    public function completed(int $worker, array $result) : void{
        $this->results[$worker] = $result;
        if(--$this->remaining !== 0){ return; }
        ksort($this->results);
        file_put_contents($this->getServer()->getDataPath() . 'network-probe-results.json',
            json_encode($this->results, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->getServer()->shutdown();
    }
}
