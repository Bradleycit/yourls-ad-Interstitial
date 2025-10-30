# YOURLS Ad Interstitial Plugin

**Show a full-screen ad with logo, background image, and countdown before redirecting.**

Perfect for **monetizing short links** with **AdSense, banners, or branding**.

---

## Features

| Feature | Description |
|-------|-----------|
| **Full-Screen Ad Page** | Intercepts every short link redirect |
| **Custom Logo** | Add your brand logo at the top |
| **Background Image or Color** | Full-screen background with repeat/position control |
| **Countdown Timer** | Auto-redirect after 1–60 seconds |
| **"Continue Now" Button** | Click to skip delay |
| **Correct URLs** | Shows real target (`google.com`) + short URL (`yoursite.com/go`) |
| **AdSense Ready** | Paste any ad code |
| **Zero Errors** | Tested on **XAMPP, PHP 7.4–8.3, MariaDB** |
| **No WordPress Functions** | Pure YOURLS |

---

## Screenshots

![Ad Page with Logo](https://i.imgur.com/EXAMPLE1.png)  
*Logo + Ad + Countdown*

![Admin Settings](https://i.imgur.com/EXAMPLE2.png)  
*Easy-to-use admin panel*

---

## Installation

1. **Download** this repo
2. Copy `ad-interstitial` folder to:

3. **Activate** the plugin in YOURLS Admin → Plugins
4. Go to **Ad Interstitial** settings
5. Configure and **SAVE**

---

## Admin Settings

| Setting | Description |
|-------|------------|
| **Enable Ad Page** | Turn on/off |
| **Delay** | 1–60 seconds |
| **Ad Code** | Paste AdSense, banner, HTML |
| **Logo URL** | Direct link to `.png` or `.jpg` |
| **Logo Size** | Width/Height in pixels |
| **Background** | Color or Image URL |
| **Repeat / Position** | Full CSS control |

---

## Example Use

```html
<!-- Paste in Ad Code -->
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js"></script>
<ins class="adsbygoogle"
  style="display:block"
  data-ad-client="ca-pub-123456789"
  data-ad-slot="123456789"
  data-ad-format="auto"></ins>
<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>




Tested On

YOURLS 1.9+
PHP 7.4 – 8.3
MariaDB / MySQL
XAMPP / Live Server
Pretty Permalinks







Version,Changes
v5.9,Added logo support
v5.8,Fixed SQL + unknown keyword
v5.7,Safe DB query with Aura SQL
v5.6,Show correct target domain
v5.5,Fixed redirect URL
v5.4,Background image now works
v5.0,First working version



