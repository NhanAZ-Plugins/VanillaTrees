package main

import (
	"encoding/json"
	"sync"

	"github.com/helix-bedrock/worldgen/blocks"
)

// Preserve BDS states even when the pinned worldgen palette lacks a state.
type diskRegistry struct {
	mu     sync.Mutex
	states []blocks.State
	ids    map[string]uint32
	helix  *blocks.Registry
}

func stateKey(name string, props map[string]any) string {
	if props == nil {
		props = map[string]any{}
	}
	b, err := json.Marshal(blocks.State{Name: name, Props: props})
	if err != nil {
		panic(err)
	}
	return string(b)
}
func newDiskRegistry(r *blocks.Registry) *diskRegistry {
	d := &diskRegistry{ids: map[string]uint32{}, helix: r}
	d.StateToRuntimeID("minecraft:air", nil)
	return d
}
func (d *diskRegistry) BlockCount() int      { d.mu.Lock(); defer d.mu.Unlock(); return len(d.states) }
func (d *diskRegistry) AirRuntimeID() uint32 { return 0 }
func (d *diskRegistry) StateToRuntimeID(name string, props map[string]any) (uint32, bool) {
	key := stateKey(name, props)
	d.mu.Lock()
	defer d.mu.Unlock()
	if i, ok := d.ids[key]; ok {
		return i, true
	}
	i := uint32(len(d.states))
	d.ids[key] = i
	d.states = append(d.states, blocks.State{Name: name, Props: props})
	return i, true
}
func (d *diskRegistry) RuntimeIDToState(i uint32) (string, map[string]any, bool) {
	d.mu.Lock()
	defer d.mu.Unlock()
	if int(i) >= len(d.states) {
		return "", nil, false
	}
	s := d.states[i]
	return s.Name, s.Props, true
}
func (d *diskRegistry) FilteringBlock(uint32) uint8 { return 0 }
func (d *diskRegistry) LightBlock(uint32) uint8     { return 0 }
func (d *diskRegistry) HashToRuntimeID(hash uint32) (uint32, bool) {
	i, ok := d.helix.ByHash(hash)
	if !ok {
		return 0, false
	}
	s, ok := d.helix.State(i)
	if !ok {
		return 0, false
	}
	return d.StateToRuntimeID(s.Name, s.Props)
}
func (d *diskRegistry) RuntimeIDToHash(i uint32) (uint32, bool) {
	name, props, ok := d.RuntimeIDToState(i)
	if !ok {
		return 0, false
	}
	return blocks.Hash(blocks.State{Name: name, Props: props}), true
}
