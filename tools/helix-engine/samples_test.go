package main

import (
	"compress/gzip"
	"encoding/json"
	"os"
	"strings"
	"testing"

	"github.com/helix-bedrock/worldgen/biome"
	"github.com/helix-bedrock/worldgen/blocks"
	"github.com/helix-bedrock/worldgen/overworld"
	"github.com/helix-bedrock/worldgen/rand"
)

// Export flat-world samples for comparison with tests/bds/all-trees.js.
func TestExportSamples(t *testing.T) {
	path := os.Getenv("VANILLATREES_SAMPLES")
	if path == "" {
		t.Skip("set VANILLATREES_SAMPLES to export samples")
	}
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
	grass, _ := reg.Default("minecraft:grass_block")
	dirt, _ := reg.Default("minecraft:dirt")
	w := &World{air: air, minY: -12, maxY: 48, cells: map[[3]int32]uint32{}, unloaded: map[[2]int32]bool{}}
	for x := int32(-32); x <= 32; x++ {
		for z := int32(-32); z <= 32; z++ {
			for y := int32(-12); y < 0; y++ {
				v := dirt
				if y == -1 {
					v = grass
				}
				w.cells[[3]int32{x, y, z}] = v
			}
		}
	}
	variants := []struct {
		species  string
		width    int
		features []string
	}{
		{"spruce", 1, []string{"spruce_tree_feature"}},
		{"spruce", 2, []string{"mega_spruce_tree_feature"}},
		{"birch", 1, []string{"birch_tree_feature"}},
		{"jungle", 1, []string{"undecorated_jungle_tree_feature"}},
		{"jungle", 2, []string{"mega_jungle_tree_feature"}},
		{"acacia", 1, []string{"savanna_tree_feature"}},
		{"dark_oak", 2, []string{"roofed_tree_feature"}},
		{"cherry", 1, []string{"cherry_tree_feature"}},
		{"pale_oak", 2, []string{"pale_oak_tree_feature"}},
		{"poplar", 1, []string{"select_poplar_tree_feature"}},
		{"mangrove", 1, []string{"random_mangrove_tree_feature"}},
		{"azalea", 1, []string{"azalea_tree_feature"}},
	}
	f, err := os.Create(path)
	if err != nil {
		t.Fatal(err)
	}
	defer f.Close()
	gz := gzip.NewWriter(f)
	defer gz.Close()
	enc := json.NewEncoder(gz)
	statesPath := os.Getenv("VANILLATREES_STATES")
	states := map[string]map[string]any{}
	for _, v := range variants {
		for seed := uint32(0); seed < 200; seed++ {
			feature := v.features[int(seed)%len(v.features)]
			placed, ok := gen.PlaceFeature(feature, 0, 0, 0, rand.NewMT(seed), w)
			if !ok {
				continue
			}
			final := map[[3]int32]string{}
			for _, block := range placed.Blocks {
				state, found := reg.State(block.Block)
				if found {
					final[[3]int32{block.X, block.Y, block.Z}] = state.Name
					if statesPath != "" {
						props := map[string]any{}
						for key, value := range state.Props {
							if v, ok := value.(uint8); ok {
								props[key] = v != 0
							} else {
								props[key] = value
							}
						}
						entry := map[string]any{"name": state.Name, "props": props}
						key, _ := json.Marshal(entry)
						states[string(key)] = entry
					}
				}
			}
			shape := make([][4]any, 0)
			for pos, name := range final {
				x, y, z := pos[0], pos[1], pos[2]
				if x < -11 || x > 11 || z < -11 || z > 11 || y < 0 || y >= 36 {
					continue
				}
				kind := ""
				switch {
				case strings.HasSuffix(name, "_log"):
					kind = "log"
				case strings.Contains(name, "leaves"):
					kind = "leaf"
				case strings.Contains(name, "mangrove_roots") || name == "minecraft:dirt_with_roots":
					kind = "root"
				}
				if kind != "" {
					shape = append(shape, [4]any{x, y, z, kind})
				}
			}
			if err := enc.Encode(map[string]any{"variant": []any{v.species, v.width}, "feature": feature, "seed": seed, "shape": shape}); err != nil {
				t.Fatal(err)
			}
		}
	}
	if statesPath != "" {
		encoded, err := json.MarshalIndent(states, "", "  ")
		if err != nil {
			t.Fatal(err)
		}
		if err := os.WriteFile(statesPath, encoded, 0600); err != nil {
			t.Fatal(err)
		}
	}
}
