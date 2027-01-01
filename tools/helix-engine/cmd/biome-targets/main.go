// Select separated candidate regions using the pinned Helix biome generator.
package main

import (
	"encoding/json"
	"flag"
	"fmt"
	"math/rand"
	"os"
	"path/filepath"

	"github.com/helix-bedrock/worldgen/biome"
	"github.com/helix-bedrock/worldgen/blocks"
	"github.com/helix-bedrock/worldgen/overworld"
)

func run() error {
	data := flag.String("data", "data", "Pinned palette directory")
	seed := flag.Int64("seed", 0, "World seed")
	count := flag.Int("count", 48, "Maximum target regions")
	flag.Parse()
	if *count < 1 || *count > 512 {
		return fmt.Errorf("count must be 1..512")
	}
	open := func(name string) (*os.File, error) { return os.Open(filepath.Join(*data, name)) }
	p, err := open("block_palette.nbt")
	if err != nil {
		return err
	}
	defer p.Close()
	t, err := open("block_types.json")
	if err != nil {
		return err
	}
	defer t.Close()
	b, err := open("biomes.json")
	if err != nil {
		return err
	}
	defer b.Close()
	reg, err := blocks.Load(p, t)
	if err != nil {
		return err
	}
	ids, err := biome.LoadIDs(b)
	if err != nil {
		return err
	}
	names := map[uint32]string{}
	for name, id := range ids {
		names[id] = name
	}
	g, err := overworld.NewOverworld(*seed, reg, ids)
	if err != nil {
		return err
	}
	type point struct {
		X     int32  `json:"x"`
		Z     int32  `json:"z"`
		Biome string `json:"biome"`
	}
	points := make([]point, 0, 90601)
	for x := int32(-24000); x <= 24000; x += 160 {
		for z := int32(-24000); z <= 24000; z += 160 {
			points = append(points, point{X: x, Z: z})
		}
	}
	r := rand.New(rand.NewSource(7231))
	r.Shuffle(len(points), func(i, j int) { points[i], points[j] = points[j], points[i] })
	selected := make([]point, 0, *count)
	for _, p := range points {
		name := names[g.BiomeAt(p.X, 64, p.Z)]
		if name != "savanna" && name != "savanna_plateau" && name != "savanna_mutated" && name != "savanna_plateau_mutated" {
			continue
		}
		p.Biome = name
		selected = append(selected, p)
		if len(selected) == *count {
			break
		}
	}
	if len(selected) != *count {
		return fmt.Errorf("found only %d target regions", len(selected))
	}
	return json.NewEncoder(os.Stdout).Encode(selected)
}

func main() {
	if err := run(); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
