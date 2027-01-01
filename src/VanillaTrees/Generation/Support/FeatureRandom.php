<?php

declare(strict_types=1);

namespace VanillaTrees;

use Random\Engine\Mt19937;

/** Raw 32-bit MT draws for experiments with Bedrock feature random streams. */
final class FeatureRandom{
    private Mt19937 $engine;
    private int $position = 0;

    public function __construct(int $seed, int $skip = 0){
        if($skip < 0){ throw new \InvalidArgumentException('Negative random offset'); }
        $this->engine = new Mt19937($seed);
        for($i = 0; $i < $skip; ++$i){ $this->next(); }
    }

    public function next() : int{ ++$this->position; return unpack('V', $this->engine->generate())[1]; }

    public function position() : int{ return $this->position; }

    public function between(int $min, int $max) : int{
        if($min > $max){ throw new \InvalidArgumentException('Invalid random range'); }
        return $min + $this->next() % ($max - $min + 1);
    }

    /** A feature rule's uniform extent excludes its upper endpoint. */
    public function uniformExtent(int $min, int $maxExclusive) : int{
        if($maxExclusive <= $min){ throw new \InvalidArgumentException('Empty uniform extent'); }
        return $min + $this->next() % ($maxExclusive - $min);
    }

    public function unit() : float{
        return unpack('g', pack('g', $this->next() / 4294967296.0))[1];
    }

    public function percent(float $chance) : bool{
        if($chance >= 100){ return true; }
        if($chance <= 0){ return false; }
        $scaled = unpack('g', pack('g', $this->unit() * 100.0))[1];
        return $scaled < unpack('g', pack('g', $chance))[1];
    }
}
