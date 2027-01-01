package main

import (
	"fmt"
	"github.com/helix-bedrock/worldgen/blocks"
	"testing"
)

func TestSaplingStates(t *testing.T) {
	p, _ := data.Open("data/block_palette.nbt")
	defer p.Close()
	b, _ := data.Open("data/block_types.json")
	defer b.Close()
	reg, err := blocks.Load(p, b)
	if err != nil {
		t.Fatal(err)
	}
	seen := map[string]bool{}
	for i := 0; i < reg.Len(); i++ {
		s, _ := reg.State(uint32(i))
		switch s.Name {
		case "minecraft:cherry_sapling", "minecraft:pale_oak_sapling", "minecraft:poplar_sapling", "minecraft:mangrove_propagule", "minecraft:dark_oak_sapling":
			if !seen[s.Name] {
				t.Log(fmt.Sprintf("%s %v", s.Name, s.Props))
				for k, v := range s.Props {
					t.Logf("%s %T", k, v)
				}
				seen[s.Name] = true
			}
		}
	}
}
