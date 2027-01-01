// Export tree block states from an offline copy of selected BDS chunks.
package main

import (
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"os"
	"path/filepath"
	"strings"

	"github.com/helix-bedrock/world/leveldb"
	"github.com/helix-bedrock/world/mcdb"
	"github.com/helix-bedrock/worldgen/blocks"
)

type target struct {
	X int `json:"x"`
	Z int `json:"z"`
}
type cell struct {
	X     int            `json:"x"`
	Y     int            `json:"y"`
	Z     int            `json:"z"`
	Name  string         `json:"name"`
	Props map[string]any `json:"props,omitempty"`
}

type column struct {
	X     int    `json:"x"`
	Y     int    `json:"y"`
	Z     int    `json:"z"`
	Name  string `json:"name"`
	Biome uint32 `json:"biome"`
}

func surface(name string) bool {
	if treeBlock(name) || strings.HasSuffix(name, "_air") || name == "minecraft:air" {
		return false
	}
	switch name {
	case "minecraft:short_grass", "minecraft:tall_grass", "minecraft:fern", "minecraft:large_fern", "minecraft:leaf_litter", "minecraft:wildflowers":
		return false
	}
	return true
}

func treeBlock(name string) bool {
	return strings.HasSuffix(name, "_log") || strings.HasSuffix(name, "_wood") || strings.Contains(name, "leaves") ||
		strings.HasSuffix(name, "_stem") || strings.Contains(name, "mangrove_roots") || name == "minecraft:dirt_with_roots" ||
		name == "minecraft:hanging_roots" || name == "minecraft:vine" || name == "minecraft:mangrove_propagule" ||
		name == "minecraft:moss_carpet" || name == "minecraft:pink_petals" || name == "minecraft:creaking_heart" ||
		strings.Contains(name, "hanging_moss")
}

func run() error {
	world := flag.String("world", "", "Stopped BDS world directory")
	targets := flag.String("targets", "", "JSON array of block X/Z positions")
	data := flag.String("data", "../helix-engine/data", "Pinned palette and block type directory")
	radius := flag.Int("radius", 0, "Chunk radius around each target")
	columns := flag.Bool("columns", false, "Include surface block and biome for each column")
	flag.Parse()
	if *world == "" || *targets == "" || *radius < 0 || *radius > 3 {
		return fmt.Errorf("provide world, targets and radius 0..3")
	}
	raw, err := os.ReadFile(*targets)
	if err != nil {
		return err
	}
	var ts []target
	if err = json.Unmarshal(raw, &ts); err != nil {
		return err
	}
	p, err := os.Open(filepath.Join(*data, "block_palette.nbt"))
	if err != nil {
		return err
	}
	defer p.Close()
	t, err := os.Open(filepath.Join(*data, "block_types.json"))
	if err != nil {
		return err
	}
	defer t.Close()
	reg, err := blocks.Load(p, t)
	if err != nil {
		return err
	}
	// mcdb may write metadata on close. Work only on a private temporary copy.
	tmp, err := os.MkdirTemp("", "vanillatrees-bds-reader-")
	if err != nil {
		return err
	}
	defer func() {
		if filepath.Dir(tmp) == os.TempDir() && strings.HasPrefix(filepath.Base(tmp), "vanillatrees-bds-reader-") {
			_ = os.RemoveAll(tmp)
		}
	}()
	copyPath := filepath.Join(tmp, "world")
	if err = os.CopyFS(copyPath, os.DirFS(*world)); err != nil {
		return err
	}
	disk := newDiskRegistry(reg)
	db, err := mcdb.Open(copyPath, disk)
	if err != nil {
		return err
	}
	defer db.Close()
	enc := json.NewEncoder(os.Stdout)
	if err = enc.Encode(map[string]any{"world_seed": fmt.Sprint(db.LevelDat().RandomSeed)}); err != nil {
		return err
	}
	seen := map[[2]int]bool{}
	for _, target := range ts {
		for dz := -*radius; dz <= *radius; dz++ {
			for dx := -*radius; dx <= *radius; dx++ {
				cx, cz := (target.X>>4)+dx, (target.Z>>4)+dz
				key := [2]int{cx, cz}
				if seen[key] {
					continue
				}
				seen[key] = true
				col, err := db.LoadColumn(mcdb.ChunkPos{int32(cx), int32(cz)}, mcdb.Overworld)
				if err != nil {
					if !errors.Is(err, leveldb.ErrNotFound) {
						return fmt.Errorf("load chunk %d,%d: %w", cx, cz, err)
					}
					if err = enc.Encode(map[string]any{"chunk_x": cx, "chunk_z": cz, "missing": true}); err != nil {
						return err
					}
					continue
				}
				cells := []cell{}
				var top [256]column
				for y := -64; y < 320; y++ {
					for z := 0; z < 16; z++ {
						for x := 0; x < 16; x++ {
							id := col.Chunk.Block(uint8(x), int16(y), uint8(z), 0)
							name, props, ok := disk.RuntimeIDToState(id)
							if !ok {
								return fmt.Errorf("unknown state %d", id)
							}
							if treeBlock(name) {
								cells = append(cells, cell{cx*16 + x, y, cz*16 + z, name, props})
							}
							if *columns && surface(name) {
								top[z*16+x] = column{cx*16 + x, y, cz*16 + z, name, col.Chunk.Biome(uint8(x), int16(y), uint8(z))}
							}
						}
					}
				}
				result := map[string]any{"chunk_x": cx, "chunk_z": cz, "blocks": cells}
				if *columns {
					result["columns"] = top
				}
				if err = enc.Encode(result); err != nil {
					return err
				}
			}
		}
	}
	return nil
}
func main() {
	if err := run(); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
