package main

import (
	"bufio"
	"context"
	"encoding/json"
	"fmt"
	"github.com/NhanAZ/BedrockEngineeringSuite/internal/bds"
	"os"
	"path/filepath"
)

func main() {
	ctx := context.Background()
	root := os.Args[2]
	switch os.Args[1] {
	case "install":
		f, e := os.Open(filepath.Join(root, "catalog.json"))
		must(e)
		defer f.Close()
		c, e := bds.ReadCatalog(f)
		must(e)
		i, e := bds.Install(ctx, filepath.Join(root, "builds"), c.Builds[0])
		must(e)
		inst, e := bds.CreateInstance(ctx, filepath.Join(root, "instances"), "oaktest", i.Directory)
		must(e)
		b, _ := json.Marshal(inst)
		fmt.Println(string(b))
	case "serve":
		p, e := bds.Start(ctx, filepath.Join(root, "instances", "oaktest"))
		must(e)
		fmt.Println("BDS_READY")
		bufio.NewScanner(os.Stdin).Scan()
		must(p.Stop(ctx))
		fmt.Println("BDS_STOPPED")
	}
}
func must(e error) {
	if e != nil {
		fmt.Fprintln(os.Stderr, e)
		os.Exit(1)
	}
}
