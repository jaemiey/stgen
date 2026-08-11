# Bulk Doc Generator

Native PHP bulk document generator for MAMP with:

- visual template editor using a background image
- fixed text/image layers
- dynamic placeholder layers mapped from CSV
- per-row preview rendering
- batch SVG generation
- SMTP email sending with attachment

## Setup

1. Copy `.env.example` to `.env` if needed.
2. Create the MySQL database `stgen`.
3. Import `database/schema.sql`.
4. Open `http://localhost:8888/stgen`.

## Notes

- Uploaded files are stored under `storage/`.
- Generated outputs are saved as SVG files under `storage/generated/{job_id}/`.
- SMTP credentials are loaded from `.env`.
- Internal app navigation uses `index.php?route=...` behind the scenes, so MAMP works even when `mod_rewrite` is disabled.
- If you want raster or PDF output later, the current SVG generation service can be extended to use GD, Imagick, or a PDF pipeline.
