<?php

declare(strict_types=1);

use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\world\format\io\GlobalBlockStateHandlers;

return static function($agent, array $params) : array{
    $entries = json_decode(file_get_contents(__DIR__ . '/helix-block-states.json'), true, 512, JSON_THROW_ON_ERROR);
    $checked = 0;
    $errors = [];
    foreach($entries as $entry){
        if(in_array($entry['name'], ['minecraft:shelf_mushroom', 'minecraft:moss_carpet'], true)){ continue; }
        $tags = [];
        foreach($entry['props'] as $key => $value){
            $tags[$key] = match(true){
                is_bool($value) => new ByteTag((int) $value),
                is_int($value) => new IntTag($value),
                is_string($value) => new StringTag($value),
                default => throw new RuntimeException('Invalid property')
            };
        }
        try{
            GlobalBlockStateHandlers::getDeserializer()->deserialize(BlockStateData::current($entry['name'], $tags));
            ++$checked;
        }catch(Throwable $e){
            $errors[] = $entry['name'] . ': ' . $e->getMessage();
        }
    }
    if($errors !== []){ throw new RuntimeException(implode('; ', $errors)); }
    return ['supportedStates' => $checked];
};
