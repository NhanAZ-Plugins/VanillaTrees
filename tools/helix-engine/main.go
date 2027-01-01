// The local worker runs the pinned Helix live-world features against a snapshot.
package main

import (
	"bufio"
	"embed"
	"encoding/json"
	"fmt"
	"os"

	"github.com/helix-bedrock/worldgen/biome"
	"github.com/helix-bedrock/worldgen/blocks"
	"github.com/helix-bedrock/worldgen/overworld"
	"github.com/helix-bedrock/worldgen/rand"
)

//go:embed data/*
var data embed.FS

type Cell struct {
	X           int32          `json:"x"`
	Y           int32          `json:"y"`
	Z           int32          `json:"z"`
	Name        string         `json:"name"`
	Props       map[string]any `json:"props,omitempty"`
	Waterlogged bool           `json:"waterlogged,omitempty"`
}

type Request struct {
	Feature  string     `json:"feature"`
	Seed     uint32     `json:"seed"`
	X        int32      `json:"x"`
	Y        int32      `json:"y"`
	Z        int32      `json:"z"`
	Cells    []Cell     `json:"cells"`
	Unloaded [][2]int32 `json:"unloaded"`
	MinY     int32      `json:"minY"`
	MaxY     int32      `json:"maxY"`
}

type Result struct {
	OK     bool   `json:"ok"`
	Blocks []Cell `json:"blocks,omitempty"`
	Error  string `json:"error,omitempty"`
}

type World struct {
	air              uint32
	x, z, minY, maxY int32
	cells            map[[3]int32]uint32
	unloaded         map[[2]int32]bool
}

func (w *World) Block(x, y, z int32) (uint32, bool) {
	if x < w.x-32 || x > w.x+32 || z < w.z-32 || z > w.z+32 ||
		y < w.minY || y > w.maxY || w.unloaded[[2]int32{x >> 4, z >> 4}] {
		return 0, false
	}
	if b, ok := w.cells[[3]int32{x, y, z}]; ok {
		return b, true
	}
	return w.air, true
}
func (w *World) Biome(x, y, z int32) (uint32, bool) { return 1, true }
func (w *World) Height(x, z int32) int32 {
	for y := w.maxY; y >= w.minY; y-- {
		if b, ok := w.Block(x, y, z); ok && b != w.air {
			return y + 1
		}
	}
	return w.minY
}

func run() error {
	palette, err := data.Open("data/block_palette.nbt")
	if err != nil {
		return err
	}
	defer palette.Close()
	types, err := data.Open("data/block_types.json")
	if err != nil {
		return err
	}
	defer types.Close()
	reg, err := blocks.Load(palette, types)
	if err != nil {
		return err
	}
	biomes, err := data.Open("data/biomes.json")
	if err != nil {
		return err
	}
	defer biomes.Close()
	ids, err := biome.LoadIDs(biomes)
	if err != nil {
		return err
	}
	gen, err := overworld.NewOverworld(1, reg, ids)
	if err != nil {
		return err
	}
	air, _ := reg.Default("minecraft:air")
	stone, _ := reg.Default("minecraft:stone")
	scanner := bufio.NewScanner(os.Stdin)
	scanner.Buffer(make([]byte, 4096), 32<<20)
	encoder := json.NewEncoder(os.Stdout)
	for scanner.Scan() {
		var req Request
		if err := json.Unmarshal(scanner.Bytes(), &req); err != nil {
			if err := encoder.Encode(Result{Error: err.Error()}); err != nil {
				return err
			}
			continue
		}
		if !gen.HasFeature(req.Feature) {
			if err := encoder.Encode(Result{Error: "unknown feature"}); err != nil {
				return err
			}
			continue
		}
		w := &World{air: air, x: req.X, z: req.Z, minY: req.MinY, maxY: req.MaxY,
			cells: make(map[[3]int32]uint32, len(req.Cells)), unloaded: make(map[[2]int32]bool)}
		for _, c := range req.Unloaded {
			w.unloaded[c] = true
		}
		for _, c := range req.Cells {
			id, ok := reg.Lookup(c.Name, c.Props)
			if !ok {
				id, ok = reg.Default(c.Name)
			}
			if !ok {
				id = stone
			}
			w.cells[[3]int32{c.X, c.Y, c.Z}] = id
		}
		placed, ok := gen.PlaceFeature(req.Feature, req.X, req.Y, req.Z, rand.NewMT(req.Seed), w)
		result := Result{OK: ok}
		if ok {
			for _, p := range placed.Blocks {
				b, found := reg.State(p.Block)
				if !found {
					result = Result{Error: "unknown output state"}
					break
				}
				props := make(map[string]any, len(b.Props))
				for key, value := range b.Props {
					if v, ok := value.(uint8); ok {
						props[key] = v != 0
					} else {
						props[key] = value
					}
				}
				result.Blocks = append(result.Blocks, Cell{p.X, p.Y, p.Z, b.Name, props, p.Waterlogged})
			}
		}
		if err := encoder.Encode(result); err != nil {
			return err
		}
	}
	return scanner.Err()
}

func main() {
	if err := run(); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
