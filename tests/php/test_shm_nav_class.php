<?php
// Tests getShmHTML(): the warning and danger class must be a class of its own
// in the navbar item, not glued to "mx-2" ("mx-2text-danger" styles nothing).
//
// Run as: php tests/php/test_shm_nav_class.php   (from the repo root)

namespace ZM {
  class MenuItem {
    public static function find($params = array(), $options = array()) { return array(); }
  }
}

namespace {
  $failures = 0;

  function cache_bust($file) { return $file; }
  function getSkinFile($file) { return 'skins/classic/'.$file; }
  function canView($area) { return true; }
  function translate($string) { return $string; }
  function validHtmlStr($input) { return htmlspecialchars((string)$input, ENT_QUOTES); }
  function human_filesize($size) { return $size.'B'; }
  $shmPercent = 0;
  function getDiskPercent($path = '') { global $shmPercent; return $shmPercent; }
  define('ZM_PATH_MAP', sys_get_temp_dir());

  $skin = 'classic';
  $view = 'console';
  require_once(__DIR__.'/../../web/skins/classic/includes/functions.php');

  function shmClasses($percent) {
    global $shmPercent;
    $shmPercent = $percent;
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><ul>'.getShmHTML().'</ul>');
    libxml_clear_errors();
    $li = $doc->getElementsByTagName('li')->item(0);
    return preg_split('/\s+/', trim($li->getAttribute('class')));
  }

  foreach (array(50 => null, 95 => 'text-warning', 99 => 'text-danger') as $percent => $want) {
    $classes = shmClasses($percent);
    $ok = in_array('mx-2', $classes, true) && ($want === null ? count($classes) == 3 : in_array($want, $classes, true));
    if ($ok) {
      echo "  ok shm at $percent%\n";
    } else {
      $failures++;
      echo "  FAIL shm at $percent%: classes ".implode(' ', $classes)."\n";
    }
  }
  exit($failures ? 1 : 0);
}
