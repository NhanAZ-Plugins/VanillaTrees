<?php

declare(strict_types=1);

namespace VanillaTrees;

use pocketmine\block\Block;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use RuntimeException;
use Throwable;

/**
 * Installs the plugin's block-state serializers in each chunk worker.
 * Workers receive only scalar state descriptions, never live block objects.
 */
final class NetworkBlockMappingTask extends AsyncTask{
    public function __construct(private string $payload){}

    public static function capture() : string{
        $serializer = GlobalBlockStateHandlers::getSerializer();
        $states = [];
        foreach(RuntimeBlockStateRegistry::getInstance()->getAllKnownStates() as $id=>$block){
            if(!str_starts_with(get_class($block), __NAMESPACE__ . '\\')){ continue; }
            $data = $serializer->serialize($id);
            $properties = [];
            foreach($data->getStates() as $name=>$tag){
                $type = match(true){
                    $tag instanceof ByteTag => 'byte',
                    $tag instanceof IntTag => 'int',
                    $tag instanceof StringTag => 'string',
                    default => throw new RuntimeException('Unsupported block state property ' . get_class($tag))
                };
                $properties[$name] = [$type, $tag->getValue()];
            }
            $states[$id] = [$data->getName(), $properties];
        }
        return json_encode($states, JSON_THROW_ON_ERROR);
    }

    public function onRun() : void{
        try{
            $registry = RuntimeBlockStateRegistry::getInstance();
            $serializer = GlobalBlockStateHandlers::getSerializer();
            $types = [];
            $ids = [];
            $states = json_decode($this->payload, true, 512, JSON_THROW_ON_ERROR);
            if(!is_array($states)){ throw new RuntimeException('Invalid block state map'); }
            foreach($states as $id=>$entry){
                if(!is_int($id) || !is_array($entry) || !isset($entry[0], $entry[1]) ||
                    !is_string($entry[0]) || !is_array($entry[1])){
                    throw new RuntimeException('Invalid block state entry');
                }
                $properties = [];
                foreach($entry[1] as $name=>$property){
                    if(!is_string($name) || !is_array($property) || !isset($property[0], $property[1])){
                        throw new RuntimeException('Invalid block state property');
                    }
                    [$type,$value] = $property;
                    $properties[$name] = match($type){
                        'byte' => is_int($value) ? new ByteTag($value) : throw new RuntimeException('Invalid byte state'),
                        'int' => is_int($value) ? new IntTag($value) : throw new RuntimeException('Invalid integer state'),
                        'string' => is_string($value) ? new StringTag($value) : throw new RuntimeException('Invalid string state'),
                        default => throw new RuntimeException('Unknown block state property type')
                    };
                }
                // UnknownBlock is how the worker represents a plugin's internal state ID.
                // Use its reconstructed ID as the serializer callback receives that block.
                $block = $registry->fromStateId($id);
                $types[$block->getTypeId()][$block->getStateId()] = BlockStateData::current($entry[0], $properties);
                $ids[$id] = $entry[0];
            }
            foreach($types as $typeId=>$_){
                $marker = new Block(new BlockIdentifier($typeId), 'VanillaTrees network mapping',
                    new BlockTypeInfo(BlockBreakInfo::instant()));
                if($serializer->isRegistered($marker)){
                    throw new RuntimeException("Block type $typeId already has a worker serializer");
                }
            }
            foreach($types as $typeId=>$properties){
                $marker = new Block(new BlockIdentifier($typeId), 'VanillaTrees network mapping',
                    new BlockTypeInfo(BlockBreakInfo::instant()));
                $serializer->map($marker, static fn(Block $block) =>
                    $properties[$block->getStateId()] ?? throw new RuntimeException('Unknown VanillaTrees block state'));
            }
            // Verify that every state is present in the worker's network palette.
            $translator = TypeConverter::getInstance()->getBlockTranslator();
            foreach($ids as $id=>$expected){
                if($translator->internalIdToNetworkStateData($id)->getName() !== $expected){
                    throw new RuntimeException("Incorrect network block mapping for $expected");
                }
            }
            $this->setResult('');
        }catch(Throwable $e){
            $this->setResult($e->getMessage());
        }
    }

    public function onCompletion() : void{
        $result = $this->getResult();
        if(is_string($result) && $result !== ''){
            Server::getInstance()->getLogger()->error('VanillaTrees could not initialize chunk worker block mappings: ' . $result);
        }
    }
}
