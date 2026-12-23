<?php
// ajax/status.php answered the events entity with the events of any monitor once
// the user had the Events view permission, so a user denied a monitor could list
// its events by id, or every monitor's events without one. The query now keeps
// to the monitors the user can view.
//
// status.php declares functions, so each scenario runs in a child php process.
//
// Run as: php tests/php/test_status_events_monitor_limit.php

namespace ZM {
  function Debug($m) {}
  function Error($m) {}
}

namespace {
  $root = isset($argv[1]) ? rtrim($argv[1], '/') : __DIR__.'/../..';

  if (!isset($argv[2])) {
    // case => text the events query must contain, or null for no monitor limit
    $cases = array(
      'restricted_with_id' => 'Events.MonitorId = :selector0 AND Events.MonitorId IN (5,7)',
      'restricted_no_id' => 'WHERE Events.MonitorId IN (5,7)',
      'none_viewable' => 'WHERE Events.MonitorId IN (0)',
      'unrestricted' => null,
    );
    $failures = 0;
    foreach ($cases as $case => $expect) {
      $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '
        .escapeshellarg($root).' '.escapeshellarg($case).' 2>/dev/null';
      $output = array();
      exec($cmd, $output, $rc);
      $got = implode("\n", $output);
      $ok = ($expect === null) ? (strpos($got, 'FROM Events') !== false and strpos($got, 'IN (') === false)
        : (strpos($got, $expect) !== false);
      if (!$ok) $failures++;
      echo ($ok ? 'ok' : 'FAIL').' - '.$case.($ok ? '' : ' (got '.trim($got).')')."\n";
    }
    exit($failures ? 1 : 0);
  }

  class StopRequest extends Exception {}
  class FakeUser {
    public $viewable;
    function __construct($viewable) { $this->viewable = $viewable; }
    function viewableMonitorIds() { return $this->viewable; }
    function unviewableMonitorIds() { return $this->viewable === null ? array() : array(6); }
  }
  define('ZM_OPT_USE_AUTH', false);
  define('ZM_AUTH_RELAY', 'none');
  define('MYSQL_FMT_DATETIME_SHORT', '%y/%m/%d %H:%i:%S');

  function canView($area) { return true; }
  function daemonCheck() { return true; }
  function getLoad() { return 0; }
  function getDiskPercent() { return 0; }
  function translate($s) { return $s; }
  function validJsStr($v) { return (is_null($v) or is_array($v)) ? '' : strip_tags(addslashes($v)); }
  function validInt($v) { return is_array($v) ? '' : preg_replace('/[^\-\d]/', '', $v); }
  function validCardinal($v) { return is_scalar($v) ? preg_replace('/\D/', '', $v) : ''; }
  function dbFetchOne($sql, $col = null, $params = array()) { return array(); }
  function dbFetchAll($sql, $col = null, $params = array()) { echo $sql."\n"; return array(); }
  function ajaxResponse($data = array()) { throw new StopRequest('ok'); }
  function ajaxError($m) { echo "error: $m\n"; throw new StopRequest($m); }

  $case = $argv[2];
  $user = new FakeUser($case === 'unrestricted' ? null : ($case === 'none_viewable' ? array() : array(5, 7)));
  $_REQUEST = array('entity' => 'events', 'element' => 'Id');
  if ($case === 'restricted_with_id') $_REQUEST['id'] = '6';

  ini_set('display_errors', '0');
  error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
  try {
    set_include_path($root.'/web'.PATH_SEPARATOR.get_include_path());
    include $root.'/web/ajax/status.php';
  } catch (StopRequest $e) {
  } catch (Throwable $e) {
    echo 'threw: '.$e->getMessage()."\n";
  }
  exit(0);
}
