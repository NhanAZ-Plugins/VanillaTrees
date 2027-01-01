<?php

declare(strict_types=1);

namespace VanillaTrees;

use RuntimeException;

/**
 * Validates the compressed model formats before they are used by generators.
 *
 * @phpstan-type FungalCell array{int,int,int,string,array<string,bool|int|string>}
 * @phpstan-type FungalModel array{schema:int,templates:array<string,list<list<FungalCell>>>}
 * @phpstan-type Cell array{int,int,int,string,string}
 * @phpstan-type AxisCell array{int,int,int,string}
 * @phpstan-type LayerCell array{int,int,string}
 * @phpstan-type Point array{int,int,int}
 * @phpstan-type CellMap array<string,Cell>
 * @phpstan-type CoherentVariant array{samples:list<string>,groupOf:list<int>,groups:list<list<int>>}
 * @phpstan-type CoherentModel array{schema:int,variants:array<string,CoherentVariant>,poplarLayers:list<list<array{int,string}>>}
 * @phpstan-type TreeVariant array{stems:list<list<AxisCell>>,branches:list<list<list<AxisCell>>>,counts:list<list<int>>,masks:array<string,list<list<AxisCell>>>,colors:list<string>,canopies:list<array{height:int,levels:array<int,list<LayerCell>>}>,roots:list<list<AxisCell>>}
 * @phpstan-type TreeModel array{schema:int,variants:array<string,TreeVariant>}
 * @phpstan-type FeatureModel array{schema:int,templates:array<string,list<list<Cell>>>,superBirchHeights:array<int,int>}
 */
final class ModelData{
    private static function decode(string $compressed) : mixed{
        $json = gzdecode($compressed);
        if($json === false){ throw new RuntimeException('Invalid model compression'); }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($data) || ($data['schema'] ?? null) !== 1){
            throw new RuntimeException('Unsupported model schema');
        }
        return $data;
    }

    /** @return array{string, mixed} */
    private static function listOf(mixed $item) : array{ return ['list', $item]; }

    /** @return array{string, mixed} */
    private static function mapOf(string $key, mixed $item) : array{ return [$key, $item]; }

    /** @param array<int,mixed> $items
     *  @return array{string, array<int,mixed>}
     */
    private static function tuple(array $items) : array{ return ['tuple', $items]; }

    /** @param array<string,mixed> $fields
     *  @return array{string, array<string,mixed>}
     */
    private static function record(array $fields) : array{ return ['record', $fields]; }

    private static function matches(mixed $value, mixed $schema) : bool{
        if($schema === 'int'){ return is_int($value); }
        if($schema === 'string'){ return is_string($value); }
        if($schema === 'state'){ return is_bool($value) || is_int($value) || is_string($value); }
        if(!is_array($schema) || !isset($schema[0], $schema[1]) || !is_array($value)){ return false; }
        [$kind, $child] = $schema;
        if($kind === 'list'){
            if(!array_is_list($value)){ return false; }
            foreach($value as $item){ if(!self::matches($item, $child)){ return false; } }
            return true;
        }
        if($kind === 'int-map' || $kind === 'string-map'){
            foreach($value as $key => $item){
                if(($kind === 'int-map' ? !is_int($key) : !is_string($key)) || !self::matches($item, $child)){
                    return false;
                }
            }
            return true;
        }
        if(!is_array($child)){ return false; }
        if($kind === 'tuple' && (!array_is_list($value) || count($value) !== count($child))){ return false; }
        if($kind !== 'tuple' && $kind !== 'record'){ return false; }
        foreach($child as $key => $item){
            if(!array_key_exists($key, $value) || !self::matches($value[$key], $item)){ return false; }
        }
        return true;
    }

    /** @return array{string,array<int,mixed>} */
    private static function axisCell() : array{ return self::tuple(['int','int','int','string']); }

    /** @return array{string,array<int,mixed>} */
    private static function cell() : array{ return self::tuple(['int','int','int','string','string']); }

    /** @phpstan-assert TreeModel $data */
    private static function validateTree(mixed $data) : void{
        $axis = self::axisCell();
        $layer = self::tuple(['int','int','string']);
        $canopy = self::record(['height'=>'int','levels'=>self::mapOf('int-map', self::listOf($layer))]);
        $variant = self::record([
            'stems'=>self::listOf(self::listOf($axis)),
            'branches'=>self::listOf(self::listOf(self::listOf($axis))),
            'counts'=>self::listOf(self::listOf('int')),
            'masks'=>self::mapOf('string-map', self::listOf(self::listOf($axis))),
            'colors'=>self::listOf('string'),
            'canopies'=>self::listOf($canopy),
            'roots'=>self::listOf(self::listOf($axis)),
        ]);
        if(!self::matches($data, self::record(['schema'=>'int','variants'=>self::mapOf('string-map', $variant)]))){
            throw new RuntimeException('Invalid tree model structure');
        }
    }

    /** @return TreeModel */
    public static function tree(string $compressed) : array{
        $data = self::decode($compressed);
        self::validateTree($data);
        return $data;
    }

    /** @phpstan-assert CoherentModel $data */
    private static function validateCoherent(mixed $data) : void{
        $variant = self::record([
            'samples'=>self::listOf('string'),
            'groupOf'=>self::listOf('int'),
            'groups'=>self::listOf(self::listOf('int')),
        ]);
        $layer = self::tuple(['int','string']);
        if(!self::matches($data, self::record([
            'schema'=>'int','variants'=>self::mapOf('string-map', $variant),
            'poplarLayers'=>self::listOf(self::listOf($layer)),
        ]))){
            throw new RuntimeException('Invalid coherent model structure');
        }
    }

    /** @return CoherentModel */
    public static function coherent(string $compressed) : array{
        $data = self::decode($compressed);
        self::validateCoherent($data);
        return $data;
    }

    /** @phpstan-assert FeatureModel $data */
    private static function validateFeatures(mixed $data) : void{
        if(!self::matches($data, self::record([
            'schema'=>'int',
            'templates'=>self::mapOf('string-map', self::listOf(self::listOf(self::cell()))),
            'superBirchHeights'=>self::mapOf('int-map', 'int'),
        ]))){
            throw new RuntimeException('Invalid feature model structure');
        }
    }

    /** @return FeatureModel */
    public static function features(string $compressed) : array{
        $data = self::decode($compressed);
        if(is_array($data)){ $data['superBirchHeights'] ??= []; }
        self::validateFeatures($data);
        return $data;
    }
    /** @phpstan-assert FungalModel $data */
    private static function validateFungal(mixed $data) : void{
        $cell = self::tuple(['int','int','int','string',self::mapOf('string-map','state')]);
        if(!self::matches($data, self::record([
            'schema'=>'int','templates'=>self::mapOf('string-map',self::listOf(self::listOf($cell))),
        ]))){
            throw new RuntimeException('Invalid fungal model structure');
        }
    }

    /** @return FungalModel */
    public static function fungi(string $compressed) : array{
        $data = self::decode($compressed);
        self::validateFungal($data);
        return $data;
    }

}
