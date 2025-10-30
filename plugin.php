<?php
/*
Plugin Name: Ad Interstitial (v6.3 — Click Tracking + Fixed Syntax)
Version: 6.3
Description: Full-screen ad with LOGO + CLICK TRACKING. All errors fixed.
*/

if ( ! defined( 'YOURLS_ABSPATH' ) ) die();

// ---------------------------------------------------------------------
// 1. AUTO-CREATE TRACKING TABLE
// ---------------------------------------------------------------------
yourls_add_action('plugins_loaded', 'ad_interstitial_create_table');
function ad_interstitial_create_table() {
    global $ydb;
    $table = YOURLS_DB_TABLE_URL . '_adstats';
    $sql = "CREATE TABLE IF NOT EXISTS `$table` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `keyword` VARCHAR(200) NOT NULL,
        `timestamp` DATETIME NOT NULL,
        `event` ENUM('view','click') NOT NULL,
        `ip` VARCHAR(45),
        `user_agent` TEXT,
        INDEX(`keyword`),
        INDEX(`event`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $ydb->query($sql);
}

// ---------------------------------------------------------------------
// 2. LOG EVENT — USE perform()
// ---------------------------------------------------------------------
function ad_interstitial_log_event($keyword, $event) {
    global $ydb;
    $table = YOURLS_DB_TABLE_URL . '_adstats';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $sql = "INSERT INTO `$table` (keyword, timestamp, event, ip, user_agent) VALUES (:keyword, NOW(), :event, :ip, :ua)";
    $ydb->perform($sql, array(
        'keyword' => $keyword,
        'event' => $event,
        'ip' => substr($ip, 0, 45),
        'ua' => substr($ua, 0, 255)
    ));
}

// ---------------------------------------------------------------------
// 3. INTERCEPT REDIRECT
// ---------------------------------------------------------------------
yourls_add_filter('redirect_location', 'force_ad_page');
function force_ad_page($url, $code) {
    error_log("AD PLUGIN: Redirecting to $url");

    $opts = yourls_get_option('ad_interstitial_opts', array(
        'enabled' => true,
        'delay' => 10,
        'ad_code' => '<div style="background:#ffeb3b;padding:40px;border:4px solid #f57c00;font-weight:bold;text-align:center;font-size:20px;color:#d35400;border-radius:12px;">TEST AD: WORKING!</div>',
        'bg_type' => 'color',
        'bg_color' => '#e3f2fd',
        'bg_image_url' => '',
        'bg_image_repeat' => 'no-repeat',
        'bg_image_position' => 'center center',
        'logo_url' => 'https://via.placeholder.com/200x80.png?text=LOGO',
        'logo_width' => '200',
        'logo_height' => '80',
    ));

    if (empty($opts['enabled'])) return $url;

    global $ydb;

    $keyword = 'unknown';
    if (!empty($_REQUEST['id'])) {
        $keyword = $_REQUEST['id'];
    } else {
        $table = YOURLS_DB_TABLE_URL;
        $clean_url = yourls_sanitize_url($url);
        $sql = "SELECT keyword FROM `$table` WHERE url = :url LIMIT 1";
        $result = $ydb->fetchValue($sql, array('url' => $clean_url));
        if ($result) $keyword = $result;
    }

    ad_interstitial_log_event($keyword, 'view');

    $title = 'Redirecting...';
    if (function_exists('yourls_get_keyword_title') && $keyword !== 'unknown') {
        $title = yourls_get_keyword_title($keyword);
    }
    if ($title === false || empty($title)) {
        $host = parse_url($url, PHP_URL_HOST);
        $title = $host ?: $url;
    }

    $site = yourls_get_yourls_site();
    $short_url = $site . '/' . $keyword;

    $logo_html = '';
    if (!empty($opts['logo_url'])) {
        $logo_url = filter_var(trim($opts['logo_url']), FILTER_VALIDATE_URL);
        $width = (int)$opts['logo_width'] > 0 ? (int)$opts['logo_width'] : 200;
        $height = (int)$opts['logo_height'] > 0 ? (int)$opts['logo_height'] : 80;
        if ($logo_url) {
            $logo_html = '<img src="' . htmlspecialchars($logo_url) . '" alt="Logo" style="width:' . $width . 'px;height:' . $height . 'px;max-width:100%;height:auto;margin-bottom:20px;">';
        }
    }

    $bg_style = '';
    $bg_color = preg_match('/^#[a-f0-9]{6}$/i', $opts['bg_color']) ? $opts['bg_color'] : '#e3f2fd';

    if ($opts['bg_type'] === 'image' && !empty($opts['bg_image_url'])) {
        $image_url = filter_var(trim($opts['bg_image_url']), FILTER_VALIDATE_URL);
        if ($image_url) {
            $repeat = in_array($opts['bg_image_repeat'], ['repeat','repeat-x','repeat-y']) ? $opts['bg_image_repeat'] : 'no-repeat';
            $position = htmlspecialchars($opts['bg_image_position'], ENT_QUOTES);
            $bg_style = "
                background-image: url('$image_url');
                background-repeat: $repeat;
                background-position: $position center;
                background-size: cover;
                background-color: $bg_color;
            ";
        } else {
            $bg_style = "background-color: $bg_color;";
        }
    } else {
        $bg_style = "background-color: $bg_color;";
    }

    $ad = $opts['ad_code'] ?: '<p style="color:red;">(No ad)</p>';
    $delay = (int)$opts['delay'];

    $safe_url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $js_url = json_encode($url);
    $display_title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $display_short = htmlspecialchars($short_url, ENT_QUOTES, 'UTF-8');

    $click_url = yourls_add_query_arg('adclick', $keyword, $safe_url);

    $html = <<<HTML
<!DOCTYPE html>
<html><head>
<meta charset="utf-8">
<title>Redirecting to $display_title</title>
<meta http-equiv="refresh" content="$delay;url=$click_url">
<style>
* {box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;font-family:Arial,sans-serif;}
body{
  $bg_style
  display:flex;justify-content:center;align-items:center;
}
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
<div class="ad">$ad</div>
<p><a href="$click_url" id="continue-btn">Continue Now</a></p>
<p><small>Short: <code>$display_short</code></small></p>
</div>
<script>
setTimeout(function() { location.href = "$click_url"; }, $delay * 1000);
document.getElementById('continue-btn').addEventListener('click', function(e) {
    fetch('?adtrack=click&keyword=<?php echo urlencode($keyword); ?>', {method: 'GET'});
});
</script>
</body></html>
HTML;

    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $html;
    die();
}

// ---------------------------------------------------------------------
// 4. TRACK CLICK VIA AJAX
// ---------------------------------------------------------------------
yourls_add_action('init', 'ad_interstitial_track_click');
function ad_interstitial_track_click() {
    if (isset($_GET['adtrack']) && $_GET['adtrack'] === 'click' && !empty($_GET['keyword'])) {
        $keyword = yourls_sanitize_keyword($_GET['keyword']);
        ad_interstitial_log_event($keyword, 'click');
        exit;
    }
}

// ---------------------------------------------------------------------
// 5. HANDLE CLICK REDIRECT
// ---------------------------------------------------------------------
yourls_add_filter('redirect_location', 'ad_interstitial_handle_click', 1);
function ad_interstitial_handle_click($url) {
    if (isset($_GET['adclick']) && !empty($_GET['adclick'])) {
        $keyword = yourls_sanitize_keyword($_GET['adclick']);
        $table = YOURLS_DB_TABLE_URL;
        global $ydb;
        $sql = "SELECT url FROM `$table` WHERE keyword = :keyword LIMIT 1";
        $result = $ydb->fetchValue($sql, array('keyword' => $keyword));
        if ($result) {
            ad_interstitial_log_event($keyword, 'click');
            yourls_redirect($result, 301);
            die();
        }
    }
    return $url;
}

// ---------------------------------------------------------------------
// 6. ADMIN PAGE + STATS
// ---------------------------------------------------------------------
yourls_add_action('plugins_loaded', 'ad_interstitial_admin_init');
function ad_interstitial_admin_init() {
    yourls_register_plugin_page('ad_interstitial', 'Ad Interstitial', 'ad_interstitial_admin_page');
}

function ad_interstitial_admin_page() {
    if (isset($_POST['save']) && yourls_verify_nonce('ad_interstitial_nonce')) {
        $opts = array(
            'enabled' => !empty($_POST['enabled']),
            'delay' => max(1, min(60, (int)$_POST['delay'])),
            'ad_code' => trim($_POST['ad_code'] ?? ''),
            'bg_type' => in_array($_POST['bg_type'], ['color','image']) ? $_POST['bg_type'] : 'color',
            'bg_color' => (preg_match('/^#[a-f0-9]{6}$/i', $_POST['bg_color'] ?? '')) ? $_POST['bg_color'] : '#e3f2fd',
            'bg_image_url' => filter_var(trim($_POST['bg_image_url'] ?? ''), FILTER_VALIDATE_URL) ?: '',
            'bg_image_repeat' => in_array($_POST['bg_image_repeat'], ['no-repeat','repeat','repeat-x','repeat-y']) ? $_POST['bg_image_repeat'] : 'no-repeat',
            'bg_image_position' => trim($_POST['bg_image_position'] ?? 'center center'),
            'logo_url' => filter_var(trim($_POST['logo_url'] ?? ''), FILTER_VALIDATE_URL) ?: '',
            'logo_width' => max(50, min(500, (int)($_POST['logo_width'] ?? 200))),
            'logo_height' => max(20, min(200, (int)($_POST['logo_height'] ?? 80))),
        );
        yourls_update_option('ad_interstitial_opts', $opts);
        echo '<div style="background:#d4edda;padding:15px;border:1px solid #c3e6cb;border-radius:4px;margin:15px 0;"><strong>SAVED!</strong></div>';
    }

    $opts = yourls_get_option('ad_interstitial_opts', array(
        'enabled' => true,
        'delay' => 10,
        'ad_code' => '<div style="background:#ffeb3b;padding:40px;border:4px solid #f57c00;font-weight:bold;text-align:center;font-size:20px;color:#d35400;border-radius:12px;">TEST AD: WORKING!</div>',
        'bg_type' => 'color',
        'bg_color' => '#e3f2fd',
        'bg_image_url' => 'https://picsum.photos/1920/1080',
        'bg_image_repeat' => 'no-repeat',
        'bg_image_position' => 'center center',
        'logo_url' => 'https://via.placeholder.com/200x80.png?text=LOGO',
        'logo_width' => 200,
        'logo_height' => 80,
    ));

    yourls_nonce_field('ad_interstitial_nonce');
    ?>
    <div style="max-width:900px;margin:20px 0;font-family:Arial;">
        <h2>Ad Interstitial Settings</h2>
        <form method="post">
            <?php yourls_nonce_field('ad_interstitial_nonce'); ?>
            <p><input type="checkbox" name="enabled" value="1" <?php echo $opts['enabled'] ? 'checked' : ''; ?> /> <strong style="color:green;">SHOW AD PAGE</strong></p>
            <p><strong>Delay:</strong> <input type="number" name="delay" min="1" max="60" value="<?php echo $opts['delay']; ?>" style="width:80px;" /> sec</p>
            <p><strong>Ad Code:</strong><br><textarea name="ad_code" style="width:100%;height:100px;font-family:monospace;"><?php echo htmlspecialchars($opts['ad_code']); ?></textarea></p>

            <hr><h3>Logo</h3>
            <p><strong>Logo URL:</strong> <input type="url" name="logo_url" style="width:100%;" value="<?php echo htmlspecialchars($opts['logo_url']); ?>" /></p>
            <p><strong>Width:</strong> <input type="number" name="logo_width" min="50" max="500" value="<?php echo $opts['logo_width']; ?>" style="width:80px;" /> px &nbsp;
               <strong>Height:</strong> <input type="number" name="logo_height" min="20" max="200" value="<?php echo $opts['logo_height']; ?>" style="width:80px;" /> px</p>

            <hr><h3>Background</h3>
            <p><strong>Type:</strong>
                <label><input type="radio" name="bg_type" value="color" <?php echo $opts['bg_type']==='color'?'checked':''; ?> onclick="showColor()"> Color</label>
                <label><input type="radio" name="bg_type" value="image" <?php echo $opts['bg_type']==='image'?'checked':''; ?> onclick="showImage()"> Image</label>
            </p>
            <div id="color-row" style="display:<?php echo $opts['bg_type']==='color'?'block':'none'; ?>;">
                <p><strong>Color:</strong> <input type="text" name="bg_color" value="<?php echo htmlspecialchars($opts['bg_color']); ?>" /></p>
            </div>
            <div id="image-rows" style="display:<?php echo $opts['bg_type']==='image'?'block':'none'; ?>;">
                <p><strong>Image URL:</strong> <input type="url" name="bg_image_url" style="width:100%;" value="<?php echo htmlspecialchars($opts['bg_image_url']); ?>" /></p>
                <p><strong>Repeat:</strong>
                    <select name="bg_image_repeat">
                        <option value="no-repeat" <?php echo $opts['bg_image_repeat']==='no-repeat'?'selected':''; ?>>No repeat</option>
                        <option value="repeat" <?php echo $opts['bg_image_repeat']==='repeat'?'selected':''; ?>>Repeat</option>
                        <option value="repeat-x" <?php echo $opts['bg_image_repeat']==='repeat-x'?'selected':''; ?>>Repeat X</option>
                        <option value="repeat-y" <?php echo $opts['bg_image_repeat']==='repeat-y'?'selected':''; ?>>Repeat Y</option>
                    </select>
                </p>
                <p><strong>Position:</strong> <input type="text" name="bg_image_position" value="<?php echo htmlspecialchars($opts['bg_image_position']); ?>" placeholder="center center" /></p>
            </div>

            <p><input type="submit" name="save" value="SAVE & TEST" class="button button-primary" style="font-weight:bold;" /></p>
        </form>

        <hr>
        <h2>Click Tracking Stats</h2>
        <?php
        global $ydb;
        $table = YOURLS_DB_TABLE_URL . '_adstats';
        $exists = $ydb->fetchValue("SHOW TABLES LIKE '$table'");
        if ($exists):
            $stats = $ydb->fetchAll("SELECT keyword, COUNT(*) as total, SUM(event='view') as views, SUM(event='click') as clicks FROM `$table` GROUP BY keyword ORDER BY views DESC");
            if ($stats):  // FIXED: was $2
        ?>
        <table style="width:100%;border-collapse:collapse;">
            <tr style="background:#f0f0f0;">
                <th style="padding:10px;text-align:left;">Short Link</th>
                <th style="padding:10px;text-align:center;">Views</th>
                <th style="padding:10px;text-align:center;">Clicks</th>
                <th style="padding:10px;text-align:center;">CTR</th>
            </tr>
            <?php foreach ($stats as $row):
                $ctr = $row['views'] > 0 ? round(($row['clicks'] / $row['views']) * 100, 1) : 0;
                $short = yourls_get_yourls_site() . '/' . $row['keyword'];
            ?>
            <tr>
                <td style="padding:8px;"><code><?php echo htmlspecialchars($short); ?></code></td>
                <td style="padding:8px;text-align:center;"><?php echo $row['views']; ?></td>
                <td style="padding:8px;text-align:center;"><?php echo $row['clicks']; ?></td>
                <td style="padding:8px;text-align:center;font-weight:bold;color:<?php echo $ctr >= 80 ? 'green' : 'orange'; ?>;"><?php echo $ctr; ?>%</td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p>No data yet. Click a short link to start tracking!</p>
        <?php endif; ?>
        <?php else: ?>
        <p style="color:red;">Table <code><?php echo $table; ?></code> not found. It will be created on next page load.</p>
        <?php endif; ?>
        <p><small>Stats update in real-time. Refresh to see changes.</small></p>

        <script>
        function showColor() { document.getElementById('color-row').style.display='block'; document.getElementById('image-rows').style.display='none'; }
        function showImage() { document.getElementById('color-row').style.display='none'; document.getElementById('image-rows').style.display='block'; }
        </script>
    </div>
    <?php
}