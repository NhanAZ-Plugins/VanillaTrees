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

    public static function readUnsignedInt(string $bytes, bool $bigEndian = false) : int{
        $decoded = unpack($bigEndian ? 'Nvalue' : 'Vvalue', $bytes);
        $value = $decoded['value'] ?? null;
        if(!is_int($value)){ throw new \UnexpectedValueException('Invalid unsigned integer'); }
        return $value;
    }

    public static function readFloat(string $bytes, int $offset = 0) : float{
        $decoded = unpack('gvalue', $bytes, $offset);
        $value = $decoded['value'] ?? null;
        if(!is_float($value)){ throw new \UnexpectedValueException('Invalid float'); }
        return $value;
    }

    public static function float32(float $value) : float{ return self::readFloat(pack('g', $value)); }

    public function next() : int{ ++$this->position; return self::readUnsignedInt($this->engine->generate()); }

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
        return self::float32($this->next() / 4294967296.0);
    }

    public function percent(float $chance) : bool{
        if($chance >= 100){ return true; }
        if($chance <= 0){ return false; }
        $scaled = self::float32($this->unit() * 100.0);
        return $scaled < self::float32($chance);
    }
}
