I want to build a web site to showcase the best photos (and videos) for my family for each year.  I want to store the photos on Cloudflare R2.  Videos are fine, too.

I want to source the photos from the Mac Photos application on this machine.  They should generally be from "Favorites" filtered by the criteria where at least one person in my family is in the photo.

I want to export and upload all of these favorites (photos and videos) into R2 (full resolution)

Then, I want to auto-choose the best of the last year in two categories:
1. Everyone in the family (all of the below)
2. Each of the following people in the photo (obviously these can all overlap)
- Brian Rosenthal
- Jeannie / Eugenie Lang Rosenthal
- Lilly Rosenthal
- Charlie Rosenthal
- Eve Rosenthal

There should be a production site and also an admin site.

The admin site should let me select and re-order the photos for each category.

The production site should be "photos.jeannierosenthal.org" and admin.photos.jeannierosenthal.org should be the admin site.

I want to model the site after https://judyrosenthal.com/ and https://www.lillyrosenthal.org (so Astro site, driven by full-bleed photos and video).  The menu though should be by year.  So, 2026 2025 2024 Previous.  There should be a filter which defaults to "Family" but you can change it to a particular individual.

Previous should go to a list of years.

I want to just do the first year first (2026).

It should be placed in the directory ~/vibe_coding/photos.jeannierosenthal.org

The project should follow the guidelines here ~/vibe_coding/guidelines/project_guidelines.md
www/ should be the astro site.
admin.photos.jeannierosenthal.org/ should be the admin site.

In this case, we need to deploy two sites in the deployment script.

The admin site should follow the same standards as ~/vibe_coding/guidelines/php-guidelines.md

Note the site should be deployed into the machine 45.56.104.146.  You can log in as root@ssh.brianrosenthal.com.  It should be installed in the user brosenthal@.  Use the mysql instance on the machine.  

Cloudflare R2 API Token credentials are in .env





