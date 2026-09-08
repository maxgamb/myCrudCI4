# Domain Graph (2.9.4-dev)

Tools > Domain Analyzer (`GET mycrud/tools/domain`, configured in
`app/Config/MyCrudRoutes.php`) enters `ToolsController::domain()` and calls
`DomainAnalyzer::analyze()` once. That analyzer remains the source of resource
classification, root candidacy/score/evidence and declared FK column pairs.
`DomainGuidanceBuilder::fromAnalysis()` produces code guidance from this same
snapshot; `DomainGuidanceInjector` integrates it into generated comments.
The existing Analysis view also contains development guidance presentation.

`app/Views/mycrud/domain_graph.php` serializes that snapshot using HTML-safe JSON
and renders a native SVG in a second Bootstrap tab. No database calls, inferred
business relations, additional classifier, API route or external dependencies
are introduced. Details reuse the already rendered Analysis development guidance.
The root marker uses the existing shortlist-or-resource-flag semantics, so roots
outside the analyzer's top-12 shortlist are still visible.

- Filter by role (including SQL views), search by case-insensitive table substring.
- Focus any table/root and its direct declared FK neighbours. Filters intersect
  with focus; filtered endpoints and their edges are hidden together.
- Click or press Enter/Space on a node to inspect evidence, confidence, root score,
  FK constraint names, column pairs and delete/update rules.
- Arrows point from child to referenced parent. Composite FKs remain individual
  column pairs, matching Analysis. Self references and parallel FKs are retained.
- Zoom with +/−; pan with scrollbars; Reset clears filters, focus and zoom.
- Dashed borders and text mark Potential Structural Root; colors and text show role.

The initial deterministic grid avoids a physics/layout dependency. It is intended
for exploratory schema inspection, not automatic business aggregate discovery.
Large/dense schemas can have crossing edges: use focus/search to reduce clutter.
No positions or graph settings are persisted. Analysis remains the initial tab.

Regression checks:

```sh
php vendor/bin/phpunit tests/MyCrud/DomainGraphTest.php --no-logging --do-not-cache-result
php vendor/bin/phpunit tests/MyCrud --no-logging --do-not-cache-result
```

Browser interaction regression: render the standalone test fixture with
`php tests/MyCrud/fixtures/domain_graph_browser.php > /tmp/domain-graph-browser.html`,
then open that HTML in a browser. It displays PASS/FAIL and checks filtering,
search, focus, details, keyboard, FK endpoints, roots, zoom, reset and empty state.

## Interaction improvements

The initial view fits the viewport. +/− changes node scale with a visible percentage;
Fit to window restores the complete view. Selection highlights the node and incident
FKs and dims unrelated objects. The details panel can be closed to enlarge the graph,
with vertical scrolling when needed, and reopened through Show details or node selection.
