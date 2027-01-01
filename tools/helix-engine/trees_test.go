package main

import (
	"github.com/helix-bedrock/worldgen/biome"
	"github.com/helix-bedrock/worldgen/blocks"
	"github.com/helix-bedrock/worldgen/overworld"
	"github.com/helix-bedrock/worldgen/rand"
	"testing"
)

func TestTreeFeatures(t *testing.T) {
	p, _ := data.Open("data/block_palette.nbt")
	defer p.Close()
	b, _ := data.Open("data/block_types.json")
	defer b.Close()
	reg, err := blocks.Load(p, b)
	if err != nil {
		t.Fatal(err)
	}
	bi, _ := data.Open("data/biomes.json")
	defer bi.Close()
	ids, err := biome.LoadIDs(bi)
	if err != nil {
		t.Fatal(err)
	}
	gen, err := overworld.NewOverworld(1, reg, ids)
	if err != nil {
		t.Fatal(err)
	}
	air, _ := reg.Default("minecraft:air")
	grass, ok := reg.Default("minecraft:grass_block")
	if !ok {
		t.Fatal("grass missing")
	}
	dirt, _ := reg.Default("minecraft:dirt")
	world := &World{air: air, minY: -12, maxY: 48, cells: map[[3]int32]uint32{}, unloaded: map[[2]int32]bool{}}
	for x := int32(-32); x <= 32; x++ {
		for z := int32(-32); z <= 32; z++ {
			for y := int32(-12); y < 0; y++ {
				v := dirt
				if y == -1 {
					v = grass
				}
				world.cells[[3]int32{x, y, z}] = v
			}
		}
	}
	for _, feature := range []string{
		"spruce_tree_feature", "mega_spruce_tree_feature", "mega_pine_tree_feature",
		"birch_tree_feature", "undecorated_jungle_tree_feature", "mega_jungle_tree_feature",
		"savanna_tree_feature", "roofed_tree_feature", "cherry_tree_feature", "pale_oak_tree_feature",
		"select_poplar_tree_feature", "random_mangrove_tree_feature", "azalea_tree_feature",
	} {
		success := 0
		for seed := uint32(0); seed < 30; seed++ {
			placed, ok := gen.PlaceFeature(feature, 0, 0, 0, rand.NewMT(seed), world)
			if ok && len(placed.Blocks) > 0 {
				success++
			}
		}
		t.Logf("%s %d/30", feature, success)
		if success == 0 {
			t.Errorf("%s never generated", feature)
		}
	}
}
