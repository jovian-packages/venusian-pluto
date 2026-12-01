# Agent guidance — jovian/venusian-pluto

1. **Read [`.okf/index.md`](.okf/index.md) first.** Open only the concepts the change touches.
2. **The contracts are Topside's** (`Surface\Contracts\Engines`, `Surface\Contracts\Graphics`, `Surface\Engines`). Ask before assuming a change to one.
3. **PlutoVG's answer, not another library's.** Every pixel is what PlutoVG makes of the call. Nothing here is made to match another engine, and no test compares against one. What PlutoVG lacks is left out and reported, never imitated.
4. **Dependencies:** venusian/topside and ext-plutovg; venusian/framework for tests. Never another extension or jovian package, not even in tests; test memory comes from PlutoVG's own surfaces. No FFI.
5. **No bulk work in PHP.** A path goes to PlutoVG in one `plutovg_path_append_segments()` call from its memory; no loop over points, segments or pixels, and no pixel is a PHP value.
6. **Tests** hold what the driver wrote: each value it maps onto PlutoVG's, each capability both ways, a frame's life, a frame on a surface that lends its place, and that an unchanged picture is not built again. They take the recorder the application gives. Pixels are read at points well inside and well outside a shape, every expected value written in the test. Run them as [`.okf/runbooks/testing.md`](.okf/runbooks/testing.md) says: in a workbench, never the repo root.
7. **Leave nothing behind.** No `vendor/`, lock file, `composer.dev.json` or scratch file stays in the repo after a run; `.gitignore` hiding it does not make it gone.
8. **House files travel with the code.** A change that alters behavior updates `README.md`, the `.okf` concept it touches (bump `generated.at`), `.okf/log.md`, and `SECURITY.md` when what the package reads or writes changes. `.github/workflows/tests.yml` runs the suite on GitHub.
9. **Version** 0.11.0, the framework's line.
