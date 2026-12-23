<?php
// ZM\User::Group_Permission($group_id) builds a missing permission row for the
// group asked for. It used to set GroupId to the user's own Id.
//
// Run as: php tests/php/test_user_group_permission_group_id.php

namespace ZM;

$failures = 0;

function check($name, $got, $want) {
  global $failures;
  if ($got === $want) {
    echo "ok - $name\n";
  } else {
    $failures++;
    echo "FAIL - $name (got ".var_export($got, true).", want ".var_export($want, true).")\n";
  }
}

$stubdir = sys_get_temp_dir().'/zm_user_gp_stubs_'.getmypid();
@mkdir($stubdir, 0700, true);
foreach (array('database.php', 'Monitor.php', 'Group.php', 'Monitor_Permission.php', 'User_Preference.php') as $stub) {
  file_put_contents($stubdir.'/'.$stub, "<?php\n");
}
file_put_contents($stubdir.'/Group_Permission.php', "<?php\nnamespace ZM;\n".
  "class Group_Permission {\n".
  "  public \$UserId; public \$GroupId;\n".
  "  static function find() { return array(); }\n".
  "  function UserId(\$v) { \$this->UserId = \$v; }\n".
  "  function GroupId(\$v) { \$this->GroupId = \$v; }\n".
  "}\n");
set_include_path($stubdir.PATH_SEPARATOR.__DIR__.'/../../web/includes'.PATH_SEPARATOR.get_include_path());

function Warning($s) {}
function Error($s) {}
function Debug($s) {}
function Info($s) {}
function array_to_hash_by_key($key, $array) { return array(); }

require_once __DIR__.'/../../web/includes/User.php';

$u = new User(array('Id' => 5, 'Username' => 'u5'));
$gp = $u->Group_Permission(9);
check('new permission is for the user', $gp->UserId, 5);
check('new permission is for the requested group', $gp->GroupId, 9);

foreach (glob($stubdir.'/*') as $f) unlink($f);
rmdir($stubdir);
exit($failures ? 1 : 0);
