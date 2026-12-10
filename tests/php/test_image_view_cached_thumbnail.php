<?php
// Run as: php tests/php/test_image_view_cached_thumbnail.php
// Each request includes the real view in a CLI child because the view calls exit().

namespace ZM {
  class Event {
    public static function find_one($params) { return new self(); }
    public function canView() { return true; }
    public function Path() { return $GLOBALS['eventDir']; }
    public function Id() { return 5; }
    public function MonitorId() { return 1; }
    public function EndDateTime() { return null; }
  }

  class Frame {
    public function Delta($delta) {}
    public function FrameId($id = null) { return 'snapshot'; }
  }

  function Debug($message) {}
  function Warning($message) {}
  function Error($message) {}
}

namespace {
  function canView($area) { return $area === 'Events'; }

  if (($argv[1] ?? '') === '--request') {
    $eventDir = $argv[2];
    $_REQUEST = array('eid' => 5, 'fid' => 'snapshot') + json_decode($argv[3], true);
    set_include_path($eventDir);
    $decodes = 0;

    // The child disables the built-in by name so we can count calls and still decode with GD.
    function imagecreatefromjpeg($path) {
      ++$GLOBALS['decodes'];
      return @imagecreatefromstring(file_get_contents($path));
    }

    ob_start();
    register_shutdown_function(function () {
      echo json_encode(array('decodes' => $GLOBALS['decodes'], 'body' => base64_encode(ob_get_clean())));
    });
    require __DIR__.'/../../web/views/image.php';
    exit();
  }

  function request_image($dir, $params) {
    $process = proc_open(
      array(PHP_BINARY, '-d', 'disable_functions=imagecreatefromjpeg', __FILE__, '--request', $dir, json_encode($params)),
      array(1 => array('pipe', 'w')),
      $pipes
    );
    if (!is_resource($process)) throw new \RuntimeException('Could not start the image view');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);
    $result = json_decode($output, true);
    if ($status !== 0 || !isset($result['decodes'], $result['body'])) {
      throw new \RuntimeException('Image view child failed: '.$output);
    }
    $result['body'] = base64_decode($result['body']);
    return $result;
  }

  function write_snapshot($path, $colour) {
    $image = imagecreatetruecolor(80, 60);
    imagefill($image, 0, 0, $colour);
    imagejpeg($image, $path);
  }

  $failures = 0;
  function check($name, $got, $want) {
    global $failures;
    if ($got === $want) {
      echo "ok - $name\n";
    } else {
      ++$failures;
      echo 'FAIL - '.$name.' (got '.var_export($got, true).', want '.var_export($want, true).")\n";
    }
  }

  $tmp = sys_get_temp_dir().'/zm_image_thumbnail_'.bin2hex(random_bytes(8));
  $source = $tmp.'/snapshot.jpg';
  $cache = $tmp.'/snapshot-40x30.jpg';
  $mtime = time() - 10;
  mkdir($tmp.'/includes', 0700, true);
  try {
    file_put_contents($tmp.'/includes/Event.php', "<?php\n");
    file_put_contents($tmp.'/includes/Frame.php', "<?php\n");

    write_snapshot($source, 0xff0000);
    $result = request_image($tmp, array('width' => 40));
    check('cache miss decodes once', $result['decodes'], 1);
    $cached = file_get_contents($cache);
    check('cache miss writes the response to the cache', $result['body'] === $cached, true);

    touch($source, $mtime);
    touch($cache, $mtime);
    foreach (array('width' => 40, 'height' => 30, 'scale' => 50) as $key => $value) {
      $result = request_image($tmp, array($key => $value));
      check("fresh $key request skips JPEG decode", $result['decodes'], 0);
      check("fresh $key request serves the cached bytes", $result['body'] === $cached, true);
    }

    $damaged = file_get_contents($source);
    // Zero the scan component count while keeping the JPEG dimensions readable.
    $scan = strpos($damaged, "\xff\xda");
    if ($scan === false) throw new \RuntimeException('Fixture is missing the JPEG start-of-scan marker');
    $damaged[$scan + 4] = "\x00";
    file_put_contents($source, $damaged);
    touch($source, $mtime);
    $size = getimagesize($source);
    check('damaged fixture has readable JPEG dimensions', array_slice($size, 0, 3), array(80, 60, IMAGETYPE_JPEG));
    check('damaged fixture cannot be decoded by GD', @imagecreatefromjpeg($source), false);
    $result = request_image($tmp, array('width' => 40));
    check('same-second damaged source still serves the cached bytes', $result['body'] === $cached, true);

    write_snapshot($source, 0x0000ff);
    touch($source, $mtime + 1);
    $result = request_image($tmp, array('width' => 40));
    check('newer source decodes once', $result['decodes'], 1);
    check('newer source replaces the cached bytes',
      $result['body'] !== $cached && $result['body'] === file_get_contents($cache), true);
  } finally {
    foreach (glob($tmp.'/includes/*') as $file) unlink($file);
    rmdir($tmp.'/includes');
    foreach (glob($tmp.'/*') as $file) unlink($file);
    rmdir($tmp);
  }

  echo $failures ? "\n$failures failed\n" : "\nall passed\n";
  exit($failures ? 1 : 0);
}
