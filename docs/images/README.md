# Brand images

Three brand-consistent images plus their editable SVG sources. All use the
explorer's own dark palette (`#0b1220`, purple `#a855f7`, blue `#3b82f6`,
green `#22c55e`, amber `#f59e0b`, red `#ef4444`) and the same 3D node/edge
motif, so the artwork matches the plugin's screens.

| File | Size | Where it is used |
| --- | --- | --- |
| `readme-cover.png` | 1280 × 640 | Banner at the top of `README.md` and the SEO/social cover. |
| `social-preview.png` | 1200 × 630 | GitHub repository social preview (Settings → General → Social preview). |
| `filament-plugin-icon.png` | 1024 × 1024 | Filament plugin directory upload (transparent corners). |
| `filament-plugin-icon-512.png` | 512 × 512 | Smaller icon variant for directories that cap the upload size. |

`src/` holds the generated SVG for each PNG. Edit the layout or palette in
`docs/build-images.mjs` (the single source of truth), not the SVG by hand.

## Regenerate

```bash
npm ci
npx playwright install chromium   # first time only
npm run docs:images
```

`docs/build-images.mjs` writes both the SVGs in `src/` and the PNGs here with
Playwright at exactly the sizes above. It does not need the demo server.

To publish the social preview, upload `social-preview.png` under the
repository's **Settings → General → Social preview**. GitHub does not read it
from the committed file automatically.
