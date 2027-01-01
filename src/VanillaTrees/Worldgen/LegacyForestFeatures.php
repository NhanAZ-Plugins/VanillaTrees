<?php

declare(strict_types=1);

namespace VanillaTrees;

/**
 * Candidate legacy feature ordering. The caller owns terrain, placement and
 * special decorations. All callbacks share the same random stream.
 */
final class LegacyForestFeatures{
    /**
     * Generate a standing shape on the supplied stream. A null result denotes
     * a feature requiring separate handling, such as a fallen tree.
     * @return list<array{int,int,int,string,string}>|null
     */
    public static function shape(string $feature, FeatureRandom $r, int $baseY,
        ?callable $clearance = null, ?callable $through = null) : ?array{
        return match($feature){
            'oak', 'birch', 'super_birch', 'spruce', 'jungle' =>
                SimpleTreeFeatureGenerator::generateWithRandom($feature,$r,$feature === 'jungle',false,$clearance),
            'oak_vines' => SimpleTreeFeatureGenerator::generateWithRandom('oak',$r,false,true,$clearance),
            'spruce_vines' => SimpleTreeFeatureGenerator::generateWithRandom('spruce',$r,false,true,$clearance),
            'fancy_oak' => FancyOakFeatureGenerator::generateWithRandom($r,$through),
            'pine' => self::pine($r,$clearance),
            'mega_jungle' => MegaTreeFeatureGenerator::generateWithRandom('jungle',$r,$baseY,false,$clearance),
            'jungle_bush' => self::jungleBush($r,$clearance),
            default => null
        };
    }

    /**
     * @return list<array{int,int,int,string,string}>
     */
    private static function pine(FeatureRandom $r, ?callable $clearance) : array{
        $height=$r->between(7,11);
        return $clearance !== null && !$clearance($height) ? [] : PineTreeFeatureGenerator::generateWithHeight($r,$height);
    }

    /**
     * Jungle bushes use jungle wood and oak foliage.
     * @return list<array{int,int,int,string,string}>
     */
    private static function jungleBush(FeatureRandom $r, ?callable $clearance) : array{
        if($clearance !== null && !$clearance(1)){ return []; }
        $cells=['0:0:0'=>[0,0,0,'l','y']];
        for($dy=-1; $dy<=1; ++$dy){
            $radius=1-$dy; $y=1+$dy;
            for($x=-$radius; $x<=$radius; ++$x) for($z=-$radius; $z<=$radius; ++$z){
                if(abs($x)===$radius && abs($z)===$radius && $r->between(0,1)===0){ continue; }
                $key="$x:$y:$z";
                if(!isset($cells[$key])){ $cells[$key]=[$x,$y,$z,'O','_']; }
            }
        }
        return array_values($cells);
    }

    /**
     * Process the selector and its decorators. $tree(feature, random) must
     * return whether placement succeeded. $decorate(kind, dx, dy, dz, state,
     * random) applies decorations relative to the original position. It owns
     * any extra draws for beehives and cocoa. Leaf litter state is [growth, facing].
     * $beeChance is the biome's effective percentage for this scatter.
     * @param callable(string,FeatureRandom):bool $tree
     */
    public static function place(string $feature, string $biome, FeatureRandom $r, callable $tree,
        callable $decorate, float $beeChance) : bool{
        $placed=false;
        if(in_array($feature,['birch','super_birch','spruce','jungle'],true) || ($feature==='oak' && $biome==='forest')){
            if($r->between(0,79)===0){ $placed=$tree('fallen_'.$feature,$r); }
        }
        if(!$placed){
            $resolved=$feature;
            if(($feature==='spruce' || ($feature==='oak' && $biome==='forest')) && $r->between(0,11)===0){
                $resolved=$feature.'_vines';
            }
            $placed=$tree($resolved,$r);
            if($placed && in_array($resolved,['oak','fancy_oak','birch','super_birch'],true) && $biome!=='jungle' && $biome!=='jungle_edge'){
                if($r->percent($beeChance)){ $decorate('beehive',0,0,0,[],$r); }
            }
            if($placed && $resolved==='jungle' && $r->between(0,4)===0){ $decorate('cocoa',0,0,0,[],$r); }
        }
        if($placed && $biome==='forest'){
            self::leafLitter($r,$decorate);
        }
        return $placed;
    }

    /** Scatter attempts consume their draws even when the destination is blocked. */
    public static function leafLitter(FeatureRandom $r, callable $decorate) : void{
        for($i=0; $i<96; ++$i){
            $z=$r->between(0,3)-$r->between(0,3);
            $x=$r->between(0,3)-$r->between(0,3);
            $y=$r->between(0,1)-$r->between(0,1);
            $state=[$r->between(0,3),$r->between(0,3)];
            $decorate('leaf_litter',$x,$y,$z,$state,$r);
        }
    }
}
