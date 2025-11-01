<?php
/*
Plugin Name: Ad Interstitial (v6.6 – Multi-Ad + Analytics)
Version: 6.6
Description: Full-screen ad with LOGO + CLICK TRACKING. Multiple ads, weighted rotation, per-ad stats + GA4 & Matomo.
*/
if ( ! defined( 'YOURLS_ABSPATH' ) ) die();

// ---------------------------------------------------------------------
// 1. AUTO-CREATE TRACKING TABLE (ad_id column)
// ---------------------------------------------------------------------
yourls_add_action( 'plugins_loaded', 'ad_interstitial_create_table' );
function ad_interstitial_create_table() {
    global $ydb;
    $table = YOURLS_DB_TABLE_URL . '_adstats';
    $sql = "CREATE TABLE IF NOT EXISTS `$table` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `keyword` VARCHAR(200) NOT NULL,
        `ad_id` INT NOT NULL DEFAULT 0,
        `timestamp` DATETIME NOT NULL,
        `event` ENUM('view','click') NOT NULL,
        `ip` VARCHAR(45),
        `user_agent` TEXT,
        INDEX(`keyword`),
        INDEX(`ad_id`),
        INDEX(`event`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $ydb->query( $sql );
}

// ---------------------------------------------------------------------
// 2. LOG EVENT (keyword + ad_id)
// ---------------------------------------------------------------------
function ad_interstitial_log_event( $keyword, $ad_id, $event ) {
    global $ydb;
    $table = YOURLS_DB_TABLE_URL . '_adstats';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $sql = "INSERT INTO `$table` (keyword, ad_id, timestamp, event, ip, user_agent)
              VALUES (:keyword, :ad_id, NOW(), :event, :ip, :ua)";
    $ydb->perform( $sql, array(
        'keyword' => $keyword,
        'ad_id' => (int) $ad_id,
        'event' => $event,
        'ip' => substr( $ip, 0, 45 ),
        'ua' => substr( $ua, 0, 255 )
    ) );
}

// ---------------------------------------------------------------------
// 3. INTERCEPT REDIRECT → pick a weighted ad + inject analytics
// ---------------------------------------------------------------------
yourls_add_filter( 'redirect_location', 'force_ad_page' );
function force_ad_page( $url, $code ) {
    $opts = yourls_get_option( 'ad_interstitial_opts', array(
        'enabled' => true,
        'delay' => 10,
        'ads' => array(),
        'bg_type' => 'color',
        'bg_color' => '#e3f2fd',
        'bg_image_url' => '',
        'bg_image_repeat' => 'no-repeat',
        'bg_image_position' => 'center center',
        'logo_url' => 'https://via.placeholder.com/200x80.png?text=LOGO',
        'logo_width' => '200',
        'logo_height' => '80',
        'ga4_enabled' => false,
        'ga4_measurement_id' => '',
        'matomo_enabled' => false,
        'matomo_url' => '',
        'matomo_site_id' => '',
    ) );

    if ( empty( $opts['enabled'] ) ) return $url;

    global $ydb;
    $keyword = 'unknown';

    // ----- find keyword -------------------------------------------------
    if ( ! empty( $_REQUEST['id'] ) ) {
        $keyword = $_REQUEST['id'];
    } else {
        $table = YOURLS_DB_TABLE_URL;
        $clean = yourls_sanitize_url( $url );
        $sql = "SELECT keyword FROM `$table` WHERE url = :url LIMIT 1";
        $result = $ydb->fetchValue( $sql, array( 'url' => $clean ) );
        if ( $result ) $keyword = $result;
    }

    // ----- weighted random ad -------------------------------------------
    $ads = $opts['ads'] ?? array();
    $chosen = null;
    $ad_id = 0;
    if ( ! empty( $ads ) ) {
        $total = array_sum( array_column( $ads, 'weight' ) );
        $rand = mt_rand( 1, $total );
        $cum = 0;
        foreach ( $ads as $i => $ad ) {
            $cum += (int) $ad['weight'];
            if ( $rand <= $cum ) {
                $chosen = $ad['code'];
                $ad_id = $i;
                break;
            }
        }
    }

    // backward compatibility
    if ( $chosen === null && ! empty( $opts['ad_code'] ) ) {
        $chosen = $opts['ad_code'];
        $ad_id = -1;
    }
    if ( $chosen === null ) {
        $chosen = '<p style="color:red;">(No ad configured)</p>';
    }

    // ----- log view ------------------------------------------------------
    ad_interstitial_log_event( $keyword, $ad_id, 'view' );

    // ----- title ---------------------------------------------------------
    $title = 'Redirecting...';
    if ( function_exists( 'yourls_get_keyword_title' ) && $keyword !== 'unknown' ) {
        $title = yourls_get_keyword_title( $keyword );
    }
    if ( $title === false || empty( $title ) ) {
        $host = parse_url( $url, PHP_URL_HOST );
        $title = $host ?: $url;
    }
    $site = yourls_get_yourls_site();
    $short_url = $site . '/' . $keyword;

    // ----- logo -----------------------------------------------------------
    $logo_html = '';
    if ( ! empty( $opts['logo_url'] ) ) {
        $logo_url = filter_var( trim( $opts['logo_url'] ), FILTER_VALIDATE_URL );
        $w = max( 50, min( 500, (int) $opts['logo_width'] ) );
        $h = max( 20, min( 200, (int) $opts['logo_height'] ) );
        if ( $logo_url ) {
            $logo_html = '<img src="' . htmlspecialchars( $logo_url ) . '" alt="Logo" style="width:' . $w . 'px;height:' . $h . 'px;max-width:100%;height:auto;margin-bottom:20px;">';
        }
    }

    // ----- background -----------------------------------------------------
    $bg_style = '';
    $bg_color = preg_match( '/^#[a-f0-9]{6}$/i', $opts['bg_color'] ) ? $opts['bg_color'] : '#e3f2fd';
    if ( $opts['bg_type'] === 'image' && ! empty( $opts['bg_image_url'] ) ) {
        $img = filter_var( trim( $opts['bg_image_url'] ), FILTER_VALIDATE_URL );
        if ( $img ) {
            $repeat = in_array( $opts['bg_image_repeat'], [ 'repeat', 'repeat-x', 'repeat-y' ] )
                ? $opts['bg_image_repeat'] : 'no-repeat';
            $pos = htmlspecialchars( $opts['bg_image_position'], ENT_QUOTES );
            $bg_style = "background-image:url('$img');background-repeat:$repeat;background-position:$pos center;background-size:cover;background-color:$bg_color;";
        } else {
            $bg_style = "background-color:$bg_color;";
        }
    } else {
        $bg_style = "background-color:$bg_color;";
    }

    // ----- analytics scripts ---------------------------------------------
    $analytics_js = '';
    $track_view_js = '';
    $track_click_js = '';

    // GA4
    if ( !empty($opts['ga4_enabled']) && !empty($opts['ga4_measurement_id']) ) {
        $ga_id = htmlspecialchars( $opts['ga4_measurement_id'] );
        $analytics_js .= <<<JS
<!-- Google Analytics (GA4) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=$ga_id"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '$ga_id', { send_page_view: false });
</script>
JS;
        $track_view_js .= "gtag('event', 'ad_view', { ad_id: $ad_id, keyword: '$keyword' });";
        $track_click_js .= "gtag('event', 'ad_click', { ad_id: $ad_id, keyword: '$keyword' });";
    }

    // Matomo
    if ( !empty($opts['matomo_enabled']) && !empty($opts['matomo_url']) && !empty($opts['matomo_site_id']) ) {
        $matomo_url = rtrim( htmlspecialchars( $opts['matomo_url'] ), '/' );
        $site_id = (int) $opts['matomo_site_id'];
        $analytics_js .= <<<JS
<!-- Matomo -->
<script>
  var _paq = window._paq = window._paq || [];
  _paq.push(['trackPageView']);
  _paq.push(['enableLinkTracking']);
  (function() {
    var u="$matomo_url/";
    _paq.push(['setTrackerUrl', u+'matomo.php']);
    _paq.push(['setSiteId', '$site_id']);
    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
    g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
  })();
</script>
JS;
        $track_view_js .= "_paq.push(['trackEvent', 'Ad', 'View', '$keyword', $ad_id]);";
        $track_click_js .= "_paq.push(['trackEvent', 'Ad', 'Click', '$keyword', $ad_id]);";
    }

    // ----- final HTML ----------------------------------------------------
    $delay = max( 1, min( 60, (int) $opts['delay'] ) );
    $safe_url = htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
    $click_url = yourls_add_query_arg( 'adclick', $keyword, $safe_url );
    $display_title = htmlspecialchars( $title, ENT_QUOTES, 'UTF-8' );
    $display_short = htmlspecialchars( $short_url, ENT_QUOTES, 'UTF-8' );
    $enc_keyword = urlencode($keyword);

    $html = <<<HTML
<!DOCTYPE html>
<html><head>
<meta charset="utf-8">
<title>Redirecting to $display_title</title>
<meta http-equiv="refresh" content="$delay;url=$click_url">
$analytics_js
<style>
* {box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;font-family:Arial,sans-serif;}
body{ $bg_style display:flex;justify-content:center;align-items:center; }
.box{background:white;padding:50px;border-radius:15px;box-shadow:0 0 40px rgba(0,0,0,0.3);max-width:650px;width:90%;text-align:center;}
h1{color:#1976d2;margin-bottom:15px;font-size:28px;}
.ad{margin:35px 0;}
a{color:#1976d2;font-weight:bold;text-decoration:none;font-size:18px;}
a:hover{text-decoration:underline;}
code{background:#f0f0f0;padding:3px 7px;border-radius:4px;font-size:14px;}
</style>
</head><body>
<div class="box">
$logo_html
<h1>Redirecting...</h1>
<p>To: <strong>$display_title</strong></p>
<div class="ad">$chosen</div>
<p><a href="$click_url" id="continue-btn">Continue Now</a></p>
<p><small>Short: <code>$display_short</code></small></p>
</div>
<script>
// Track ad view on load
$track_view_js

setTimeout(function(){location.href="$click_url";}, $delay*1000);

document.getElementById('continue-btn').addEventListener('click', function(e) {
    // Track click via AJAX (internal)
    fetch('?adtrack=click&keyword=$enc_keyword&ad_id=$ad_id', {method: 'GET'}).catch(()=>{});
    // Track click in analytics
    $track_click_js
});
</script>
</body></html>
HTML;

    header( 'Cache-Control: no-store, no-cache, must-revalidate' );
    header( 'Pragma: no-cache' );
    echo $html;
    die();
}

// ---------------------------------------------------------------------
// 4. TRACK CLICK VIA AJAX
// ---------------------------------------------------------------------
yourls_add_action( 'init', 'ad_interstitial_track_click' );
function ad_interstitial_track_click() {
    if ( isset( $_GET['adtrack'] ) && $_GET['adtrack'] === 'click' && ! empty( $_GET['keyword'] ) ) {
        $keyword = yourls_sanitize_keyword( $_GET['keyword'] );
        $ad_id = isset( $_GET['ad_id'] ) ? (int) $_GET['ad_id'] : -1;
        ad_interstitial_log_event( $keyword, $ad_id, 'click' );
        exit;
    }
}

// ---------------------------------------------------------------------
// 5. HANDLE CLICK REDIRECT
// ---------------------------------------------------------------------
yourls_add_filter( 'redirect_location', 'ad_interstitial_handle_click', 1 );
function ad_interstitial_handle_click( $url ) {
    if ( isset( $_GET['adclick'] ) && ! empty( $_GET['adclick'] ) ) {
        $keyword = yourls_sanitize_keyword( $_GET['adclick'] );
        $table = YOURLS_DB_TABLE_URL;
        global $ydb;
        $sql = "SELECT url FROM `$table` WHERE keyword = :keyword LIMIT 1";
        $result = $ydb->fetchValue( $sql, array( 'keyword' => $keyword ) );
        if ( $result ) {
            ad_interstitial_log_event( $keyword, -1, 'click' );
            yourls_redirect( $result, 301 );
            die();
        }
    }
    return $url;
}

// ---------------------------------------------------------------------
// 6. ADMIN PAGE + STATS + ANALYTICS SETTINGS
// ---------------------------------------------------------------------
yourls_add_action( 'plugins_loaded', 'ad_interstitial_admin_init' );
function ad_interstitial_admin_init() {
    yourls_register_plugin_page( 'ad_interstitial', 'Ad Interstitial', 'ad_interstitial_admin_page' );
}

function ad_interstitial_admin_page() {
    // ---- SAVE ---------------------------------------------------------
    if ( isset( $_POST['save'] ) && yourls_verify_nonce( 'ad_interstitial_nonce' ) ) {
        $ads = array();
        if ( ! empty( $_POST['ad_code'] ) && is_array( $_POST['ad_code'] ) ) {
            foreach ( $_POST['ad_code'] as $i => $code ) {
                $code = trim( $code );
                $weight = max( 1, (int) ( $_POST['ad_weight'][ $i ] ?? 1 ) );
                if ( $code !== '' ) {
                    $ads[] = array( 'code' => $code, 'weight' => $weight );
                }
            }
        }

        $opts = array(
            'enabled' => ! empty( $_POST['enabled'] ),
            'delay' => max( 1, min( 60, (int) $_POST['delay'] ) ),
            'ads' => $ads,
            'bg_type' => in_array( $_POST['bg_type'], [ 'color', 'image' ] ) ? $_POST['bg_type'] : 'color',
            'bg_color' => ( preg_match( '/^#[a-f0-9]{6}$/i', $_POST['bg_color'] ?? '' ) ) ? $_POST['bg_color'] : '#e3f2fd',
            'bg_image_url' => filter_var( trim( $_POST['bg_image_url'] ?? '' ), FILTER_VALIDATE_URL ) ?: '',
            'bg_image_repeat' => in_array( $_POST['bg_image_repeat'], [ 'no-repeat', 'repeat', 'repeat-x', 'repeat-y' ] ) ? $_POST['bg_image_repeat'] : 'no-repeat',
            'bg_image_position' => trim( $_POST['bg_image_position'] ?? 'center center' ),
            'logo_url' => filter_var( trim( $_POST['logo_url'] ?? '' ), FILTER_VALIDATE_URL ) ?: '',
            'logo_width' => max( 50, min( 500, (int) ( $_POST['logo_width'] ?? 200 ) ) ),
            'logo_height' => max( 20, min( 200, (int) ( $_POST['logo_height'] ?? 80 ) ) ),

            // Analytics
            'ga4_enabled' => !empty($_POST['ga4_enabled']),
            'ga4_measurement_id' => preg_match('/^G-[A-Z0-9]{10}$/', $_POST['ga4_measurement_id'] ?? '') ? $_POST['ga4_measurement_id'] : '',
            'matomo_enabled' => !empty($_POST['matomo_enabled']),
            'matomo_url' => filter_var(rtrim($_POST['matomo_url'] ?? '', '/'), FILTER_VALIDATE_URL) ?: '',
            'matomo_site_id' => (int)($_POST['matomo_site_id'] ?? 0),
        );
        yourls_update_option( 'ad_interstitial_opts', $opts );
        echo '<div style="background:#d4edda;padding:15px;border:1px solid #c3e6cb;border-radius:4px;margin:15px 0;"><strong>SAVED!</strong></div>';
    }

    // ---- LOAD ---------------------------------------------------------
    $opts = yourls_get_option( 'ad_interstitial_opts', array(
        'enabled' => true,
        'delay' => 10,
        'ads' => array(
            array( 'code' => '<div style="background:#ffeb3b;padding:40px;border:4px solid #f57c00;font-weight:bold;text-align:center;font-size:20px;color:#d35400;border-radius:12px;">TEST AD 1</div>', 'weight' => 1 ),
            array( 'code' => '<div style="background:#4caf50;padding:40px;border:4px solid #388e3c;color:#fff;border-radius:12px;font-weight:bold;text-align:center;font-size:20px;">TEST AD 2</div>', 'weight' => 1 ),
        ),
        'bg_type' => 'color',
        'bg_color' => '#e3f2fd',
        'bg_image_url' => '',
        'bg_image_repeat' => 'no-repeat',
        'bg_image_position' => 'center center',
        'logo_url' => 'https://via.placeholder.com/200x80.png?text=LOGO',
        'logo_width' => 200,
        'logo_height' => 80,
        'ga4_enabled' => false,
        'ga4_measurement_id' => '',
        'matomo_enabled' => false,
        'matomo_url' => '',
        'matomo_site_id' => '',
    ) );

    yourls_nonce_field( 'ad_interstitial_nonce' );
    ?>
    <div style="max-width:960px;margin:20px 0;font-family:Arial;">
        <h2>Ad Interstitial Settings</h2>
        <form method="post" id="ad-form">
            <?php yourls_nonce_field( 'ad_interstitial_nonce' ); ?>
            <p><input type="checkbox" name="enabled" value="1" <?php echo $opts['enabled'] ? 'checked' : ''; ?> /> <strong style="color:green;">SHOW AD PAGE</strong></p>
            <p><strong>Delay:</strong> <input type="number" name="delay" min="1" max="60" value="<?php echo $opts['delay']; ?>" style="width:80px;" /> sec</p>

            <hr><h3>Ads (Weighted Rotation)</h3>
            <div id="ads-container">
                <?php foreach ( ($opts['ads'] ?? []) as $i => $ad ) : ?>
                    <div class="ad-row" style="border:1px solid #ddd;padding:10px;margin-bottom:10px;position:relative;">
                        <textarea name="ad_code[<?php echo $i; ?>]" style="width:100%;height:80px;font-family:monospace;"><?php echo htmlspecialchars( $ad['code'] ); ?></textarea>
                        <p style="margin:5px 0;">
                            <label>Weight: <input type="number" name="ad_weight[<?php echo $i; ?>]" min="1" value="<?php echo $ad['weight']; ?>" style="width:60px;"></label>
                            <button type="button" class="button remove-ad" style="float:right;background:#d9534f;color:#fff;">Remove</button>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>
            <p><button type="button" id="add-ad" class="button">+ Add New Ad</button></p>

            <hr><h3>Logo</h3>
            <p><strong>Logo URL:</strong> <input type="url" name="logo_url" style="width:100%;" value="<?php echo htmlspecialchars( $opts['logo_url'] ); ?>" /></p>
            <p><strong>Width:</strong> <input type="number" name="logo_width" min="50" max="500" value="<?php echo $opts['logo_width']; ?>" style="width:80px;" /> px
               <strong>Height:</strong> <input type="number" name="logo_height" min="20" max="200" value="<?php echo $opts['logo_height']; ?>" style="width:80px;" /> px</p>

            <hr><h3>Background</h3>
            <p><strong>Type:</strong>
                <label><input type="radio" name="bg_type" value="color" <?php echo $opts['bg_type'] === 'color' ? 'checked' : ''; ?> onclick="showColor()"> Color</label>
                <label><input type="radio" name="bg_type" value="image" <?php echo $opts['bg_type'] === 'image' ? 'checked' : ''; ?> onclick="showImage()"> Image</label>
            </p>
            <div id="color-row" style="display:<?php echo $opts['bg_type'] === 'color' ? 'block' : 'none'; ?>;">
                <p><strong>Color:</strong> <input type="text" name="bg_color" value="<?php echo htmlspecialchars( $opts['bg_color'] ); ?>" placeholder="#e3f2fd" /></p>
            </div>
            <div id="image-rows" style="display:<?php echo $opts['bg_type'] === 'image' ? 'block' : 'none'; ?>;">
                <p><strong>Image URL:</strong> <input type="url" name="bg_image_url" style="width:100%;" value="<?php echo htmlspecialchars( $opts['bg_image_url'] ); ?>" /></p>
                <p><strong>Repeat:</strong>
                    <select name="bg_image_repeat">
                        <option value="no-repeat" <?php echo $opts['bg_image_repeat'] === 'no-repeat' ? 'selected' : ''; ?>>No repeat</option>
                        <option value="repeat" <?php echo $opts['bg_image_repeat'] === 'repeat' ? 'selected' : ''; ?>>Repeat</option>
                        <option value="repeat-x" <?php echo $opts['bg_image_repeat'] === 'repeat-x' ? 'selected' : ''; ?>>Repeat X</option>
                        <option value="repeat-y" <?php echo $opts['bg_image_repeat'] === 'repeat-y' ? 'selected' : ''; ?>>Repeat Y</option>
                    </select>
                </p>
                <p><strong>Position:</strong> <input type="text" name="bg_image_position" value="<?php echo htmlspecialchars( $opts['bg_image_position'] ); ?>" placeholder="center center" /></p>
            </div>

            <hr><h3>Analytics Integration</h3>

            <h4>Google Analytics 4 (GA4)</h4>
            <p><label><input type="checkbox" name="ga4_enabled" value="1" <?php echo $opts['ga4_enabled'] ? 'checked' : ''; ?> /> Enable GA4 Tracking</label></p>
            <p><strong>Measurement ID:</strong> <input type="text" name="ga4_measurement_id" placeholder="G-XXXXXXXXXX" value="<?php echo htmlspecialchars($opts['ga4_measurement_id']); ?>" style="width:200px;" /></p>
            <p><small>Events: <code>ad_view</code>, <code>ad_click</code> with <code>ad_id</code> and <code>keyword</code></small></p>

            <h4>Matomo (Self-hosted or Cloud)</h4>
            <p><label><input type="checkbox" name="matomo_enabled" value="1" <?php echo $opts['matomo_enabled'] ? 'checked' : ''; ?> /> Enable Matomo Tracking</label></p>
            <p><strong>Matomo URL:</strong> <input type="url" name="matomo_url" placeholder="https://analytics.example.com" value="<?php echo htmlspecialchars($opts['matomo_url']); ?>" style="width:100%;" /></p>
            <p><strong>Site ID:</strong> <input type="number" name="matomo_site_id" min="1" value="<?php echo $opts['matomo_site_id']; ?>" style="width:80px;" /></p>
            <p><small>Events: Category=<code>Ad</code>, Action=<code>View</code>/<code>Click</code></small></p>

            <p><input type="submit" name="save" value="SAVE & TEST" class="button button-primary" style="font-weight:bold;" /></p>
        </form>

        <hr><h2>Click-Tracking Stats (Internal)</h2>
        <?php
        global $ydb;
        $table = YOURLS_DB_TABLE_URL . '_adstats';
        $exists = $ydb->fetchValue( "SHOW TABLES LIKE '$table'" );
        if ( $exists ) :
            $stats = $ydb->fetchAll(
                "SELECT keyword, ad_id,
                        SUM(event='view') AS views,
                        SUM(event='click') AS clicks
                 FROM `$table`
                 GROUP BY keyword, ad_id
                 ORDER BY views DESC"
            );
            if ( $stats ) : ?>
                <table style="width:100%;border-collapse:collapse;">
                    <tr style="background:#f0f0f0;">
                        <th style="padding:10px;text-align:left;">Short Link</th>
                        <th style="padding:10px;text-align:center;">Ad ID</th>
                        <th style="padding:10px;text-align:center;">Views</th>
                        <th style="padding:10px;text-align:center;">Clicks</th>
                        <th style="padding:10px;text-align:center;">CTR</th>
                    </tr>
                    <?php foreach ( $stats as $row ):
                        $ctr = $row['views'] ? round( ( $row['clicks'] / $row['views'] ) * 100, 1 ) : 0;
                        $short = yourls_get_yourls_site() . '/' . $row['keyword'];
                        $adLabel = $row['ad_id'] == -1 ? 'Legacy' : $row['ad_id'];
                    ?>
                    <tr>
                        <td style="padding:8px;"><code><?php echo htmlspecialchars( $short ); ?></code></td>
                        <td style="padding:8px;text-align:center;"><?php echo $adLabel; ?></td>
                        <td style="padding:8px;text-align:center;"><?php echo $row['views']; ?></td>
                        <td style="padding:8px;text-align:center;"><?php echo $row['clicks']; ?></td>
                        <td style="padding:8px;text-align:center;font-weight:bold;color:<?php echo $ctr >= 80 ? 'green' : 'orange'; ?>;"><?php echo $ctr; ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            <?php else: ?>
                <p>No data yet.</p>
            <?php endif; ?>
        <?php else: ?>
            <p style="color:red;">Table <code><?php echo $table; ?></code> not found – it will be created on first redirect.</p>
        <?php endif; ?>

        <script>
        let adIdx = <?php echo count( $opts['ads'] ?? [] ); ?>;
        document.getElementById('add-ad').addEventListener('click', function(){
            const container = document.getElementById('ads-container');
            const div = document.createElement('div');
            div.className = 'ad-row';
            div.style = 'border:1px solid #ddd;padding:10px;margin-bottom:10px;position:relative;';
            div.innerHTML = `
                <textarea name="ad_code[${adIdx}]" style="width:100%;height:80px;font-family:monospace;" placeholder="HTML ad code..."></textarea>
                <p style="margin:5px 0;">
                    <label>Weight: <input type="number" name="ad_weight[${adIdx}]" min="1" value="1" style="width:60px;"></label>
                    <button type="button" class="button remove-ad" style="float:right;background:#d9534f;color:#fff;">Remove</button>
                </p>`;
            container.appendChild(div);
            adIdx++;
        });
        document.addEventListener('click', function(e){
            if (e.target && e.target.classList.contains('remove-ad')){
                e.target.closest('.ad-row').remove();
            }
        });
        function showColor(){document.getElementById('color-row').style.display='block';document.getElementById('image-rows').style.display='none';}
        function showImage(){document.getElementById('color-row').style.display='none';document.getElementById('image-rows').style.display='block';}
        <?php if ( $opts['bg_type'] === 'image' ): ?>showImage();<?php else: ?>showColor();<?php endif; ?>
        </script>
    </div>
    <?php
}