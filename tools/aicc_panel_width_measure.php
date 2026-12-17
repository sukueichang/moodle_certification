<?php
$before = !empty($_GET['before']) ? '1' : '0';
$mobile = !empty($_GET['mobile']) ? '1' : '0';
$pages = ['admin-home', 'instruct-home', 'examinee-home', 'venues', 'materials', 'mycourses', 'certs', 'certdownload', 'focus-admin'];
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="utf-8">
<title>Panel width measure</title>
<style>
  body { margin: 0; font: 13px Consolas, monospace; }
  iframe { width: 100%; height: 420px; border: 0; display: block; }
  pre { white-space: pre-wrap; padding: 12px; }
</style>
</head>
<body>
<pre id="out">measuring</pre>
<?php foreach ($pages as $page) { ?>
<iframe data-page="<?php echo htmlspecialchars($page, ENT_QUOTES, 'UTF-8'); ?>" src="aicc_panel_width_harness.php?page=<?php echo rawurlencode($page); ?>&amp;before=<?php echo $before; ?>"></iframe>
<?php } ?>
<script>
window.addEventListener('load', function () {
  setTimeout(function () {
    var rows = [];
    document.querySelectorAll('iframe').forEach(function (frame) {
      var m = frame.contentWindow.__AICC_PANEL_MEASURE__ || null;
      rows.push(m);
    });
    var payload = {before: <?php echo $before === '1' ? 'true' : 'false'; ?>, parentViewport: window.innerWidth + 'x' + window.innerHeight, rows: rows};
    document.getElementById('out').textContent = JSON.stringify(payload, null, 2);
    window.__AICC_PANEL_BATCH__ = payload;
  }, 400);
});
</script>
</body>
</html>
