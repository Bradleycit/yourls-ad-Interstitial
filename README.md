# YOURLS Ad Interstitial Plugin (v6.5)

**Monetize every short link with a full-screen ad page featuring logo, background, countdown, and advanced click tracking.**

Perfect for **AdSense**, **banner ads**, **branding**, or **sponsored redirects** — now with **multiple ads**, **weighted rotation**, and **per-ad analytics**.

---

## Features

| Feature | Description |
|--------|-------------|
| **Full-Screen Ad Intercept** | Every short link shows a branded ad before redirecting |
| **Multiple Ads + Weighted Rotation** | Add unlimited ads with custom weights for rotation |
| **Click & View Tracking** | Detailed stats per short URL and per ad |
| **Custom Logo** | Upload your brand logo with size control |
| **Background Image or Color** | Full CSS control: repeat, position, size |
| **Countdown Timer** | Auto-redirect after 1–60 seconds |
| **"Continue Now" Button** | Skip delay with tracked click |
| **AdSense & HTML Ready** | Paste any ad code safely |
| **Real Target URL Display** | Shows `google.com` + `yoursite.com/go` |
| **Zero Conflicts** | Pure YOURLS — no WordPress functions |
| **Admin Panel + Stats Dashboard** | Easy setup + real-time CTR analytics |

---

## Screenshots

![Ad Page with Logo and Ad](/Screenshot1.png)  
*Full-screen ad with logo, countdown, and "Continue Now" button*

![Admin Panel with Stats](/Screenshot.png)  
*Multi-ad editor, weighted rotation, and per-ad click stats*

---

## Installation

1. **Download** this repository
2. Copy the `ad-interstitial` folder to:  
   `yourls/user/plugins/ad-interstitial/`
3. Go to **YOURLS Admin → Plugins**
4. **Activate** "Ad Interstitial"
5. Click **Ad Interstitial** settings to configure

---

## Admin Settings

| Setting | Description |
|-------|-------------|
| **Enable Ad Page** | Toggle on/off globally |
| **Delay** | 1–60 seconds before auto-redirect |
| **Multiple Ads** | Add unlimited ads with HTML/code |
| **Ad Weight** | Higher = more frequent display (e.g., 3 = 3x chance) |
| **Logo URL** | Direct link to `.png`, `.jpg`, or `.svg` |
| **Logo Size** | Width (50–500px) / Height (20–200px) |
| **Background Type** | Color or full-screen image |
| **Image Repeat / Position** | Full CSS control (`no-repeat`, `center center`, etc.) |

---

## Click Tracking & Stats

- Logs **views** and **clicks** per short URL and per ad
- Table: `yourls_url_adstats`
- Stats shown in admin with:
  - Short link
  - Ad ID
  - Views / Clicks
  - **CTR %** (color-coded)

> **Note:** Stats table auto-creates on first redirect.

---

## Tested With

| Component | Version |
|---------|--------|
| **YOURLS** | 1.9+ |
| **PHP** | 7.4 – 8.3 |
| **Database** | MariaDB / MySQL |
| **Environment** | XAMPP, Apache, Nginx, Live Servers |
| **Permalinks** | Pretty Permalinks (required) |

---

## Changelog

### [6.5] – 2025-11-01
#### Added
- **Multiple ads** with **weighted rotation**
- **Per-ad click & view tracking**
- **Admin stats dashboard** with CTR
- Dynamic ad row management (add/remove)
- Improved background toggle UI

### [5.9] – 2025-10-30
#### Added
- Custom logo with width/height control

### [5.8] – 2025-10-30
#### Fixed
- SQL error with Aura SQL
- `unknown` keyword in short URL

### [5.7] – 2025-10-30
#### Changed
- Use `:url` placeholder for safe DB queries

### [5.6] – 2025-10-30
#### Fixed
- Show correct target domain (not `/localhost/shorty/unknown`)

### [5.5] – 2025-10-30
#### Fixed
- Redirect URL not showing

### [5.4] – 2025-10-30
#### Fixed
- Background image not loading

### [5.0] – 2025-10-30
#### Added
- First fully working version

---

## Example Ad Code (AdSense)

```html
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"></script>
<ins class="adsbygoogle"
     style="display:block"
     data-ad-client="ca-pub-1234567890123456"
     data-ad-slot="1234567890"
     data-ad-format="auto"
     data-full-width-responsive="true"></ins>
<script>
     (adsbygoogle = window.adsbygoogle || []).push({});
</script>