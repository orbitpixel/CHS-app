# Application typography

CHS App uses Bricolage Grotesque throughout shared screens, Bootstrap controls and fallback error pages. The variable font (weight 200–800, width 75–100, optical sizes 12–96) is served from `public/assets/fonts/bricolage-grotesque.woff` so the app works on offline/local XAMPP and retains its same-origin-only content security policy. System sans-serif fallback remains available for unsupported glyphs and while loading.

Source: Google Fonts repository, `ofl/bricolagegrotesque/BricolageGrotesque[opsz,wdth,wght].ttf` (upstream blob 9a4ca271ff84357bb8f8830ce71b85ea3571f731). The original variable TTF was repackaged as compressed WOFF without changing outlines or axes. Licensed under SIL Open Font License 1.1; the full license accompanies the font and is also in `docs/licenses/bricolage-grotesque.txt`.

No external CDN requests, new dependencies or database changes. After updating, hard-refresh any open application tabs.
