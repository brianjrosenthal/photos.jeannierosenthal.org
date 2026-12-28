// @ts-check
import { defineConfig } from 'astro/config';

// Pure static build. Slides come from src/data/site-data.json (generated from
// the admin database); media is served from PUBLIC_MEDIA_BASE (Cloudflare R2
// in production, /media locally).
export default defineConfig({
  output: 'static',
});
