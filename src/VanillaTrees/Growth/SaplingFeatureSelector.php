<?php
declare(strict_types=1);

namespace VanillaTrees;

/** Select a growth feature before consuming its shape draws. World features use their own streams. */
final class SaplingFeatureSelector{
    /**
     * @return list<array{int,int,int,string,string}>
     */
    public static function generate(string $species, int $width, int $seed, int $baseY = 0,
        ?callable $through = null) : array{
        return self::generateWithRandom($species,$width,new FeatureRandom($seed),$baseY,$through);
    }

    /**
     * Continue a caller-owned stream, including the feature selection draws.
     * @return list<array{int,int,int,string,string}>
     */
    public static function generateWithRandom(string $species, int $width, FeatureRandom $r, int $baseY = 0,
        ?callable $through = null) : array{
        if($species === 'oak' && $width === 1){
            // The weighted selector lists the ordinary tree first (weight 9),
            // followed by the fancy tree (weight 1).
            if($r->between(0,9) === 9){ return FancyOakFeatureGenerator::generateWithRandom($r,$through); }
            $clearance = $through === null ? null :
                static fn(int $height) : bool => TreeFeatureClearance::allows($height,false,$through);
            return SimpleTreeFeatureGenerator::generateWithRandom('oak',$r,false,$r->between(0,11) === 0,$clearance);
        }
        if(in_array($species,['dark_oak','pale_oak'],true) && $width === 2){
            $clearance = $through === null ? null :
                static fn(int $height) : bool => TreeFeatureClearance::allows($height,false,$through);
            $vines = $species === 'dark_oak' && $r->between(0,5) === 0;
            return RoofedFeatureGenerator::generateWithRandom($r,false,$vines,$clearance);
        }
        if(in_array($species,['spruce','jungle'],true) && $width === 2){
            $clearance = $through === null ? null :
                static fn(int $height) : bool => TreeFeatureClearance::allows($height,true,$through);
            return MegaTreeFeatureGenerator::generateWithRandom($species,$r,$baseY,false,$clearance);
        }
        if(in_array($species,['spruce','jungle'],true) && $width === 1){
            $clearance = $through === null ? null :
                static fn(int $height) : bool => TreeFeatureClearance::allows($height,false,$through);
            return SimpleTreeFeatureGenerator::generateWithRandom($species,$r,false,$r->between(0,11) === 0,$clearance);
        }
        $clearance = $through === null ? null :
            static fn(int $height) : bool => TreeFeatureClearance::allows($height,false,$through);
        if($species === 'birch' && $width === 1){ return SimpleTreeFeatureGenerator::generateWithRandom('birch',$r,false,false,$clearance); }
        if(in_array($species,['azalea','flowering_azalea'],true) && $width === 1){
            $height = 4 + $r->between(0,1);
            return $clearance !== null && !$clearance($height) ? [] : AzaleaFeatureGenerator::generateWithHeight($r,$height);
        }
        if($species === 'acacia' && $width === 1){
            $height = 5 + $r->between(0,2) + $r->between(0,2);
            return $clearance !== null && !$clearance($height) ? [] : AcaciaFeatureGenerator::generateWithHeight($r,$height);
        }
        if($species === 'cherry' && $width === 1){
            $height = 7 + $r->between(0,1);
            return $clearance !== null && !$clearance($height) ? [] : CherryFeatureGenerator::generateWithHeight($r,$height);
        }
        if($species === 'poplar' && $width === 1){
            $color = ['o','c','y'][$r->between(0,2)];
            $height = $r->between(7,10);
            return $clearance !== null && !$clearance($height) ? [] : PoplarFeatureGenerator::generateWithHeight($r,$height,$color);
        }
        throw new \InvalidArgumentException("Unsupported sapling feature $species:$width");
    }
}
