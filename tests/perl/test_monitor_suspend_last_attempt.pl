#!/usr/bin/perl
use strict;
use warnings;
use FindBin;
use lib "$FindBin::Bin/../../scripts/ZoneMinder/lib";

my ($analysing, $reads, $calls, $succeed_on, $invalidated);

BEGIN {
  $INC{'ZoneMinder/Base.pm'} = 1;
  $INC{'ZoneMinder/Config.pm'} = 1;
  $INC{'ZoneMinder/Logger.pm'} = 1;
  $INC{'ZoneMinder/Memory.pm'} = 1;
  package ZoneMinder::Base;
  our $VERSION = '0';
  package ZoneMinder::Config;
  our %Config;
  sub import { no strict 'refs'; *{caller().'::Config'} = \%Config; }
  package ZoneMinder::Logger;
  sub INFO { return 1; }
  sub logLevel { return 0; }
  sub Debug { return 1; }
  sub Info { return 1; }
  sub Warning { return 1; }
  sub Error { return 1; }
  sub Fatal { return 1; }
  sub import {
    no strict 'refs';
    my $caller = caller();
    *{$caller.'::'.$_} = \&{$_} for qw(Debug Info Warning Error Fatal INFO);
  }
  package ZoneMinder::Memory;
  sub zmMemVerify { return 1; }
  sub zmMemKey { return undef; }
  sub zmMemInvalidate { $invalidated++; return 1; }
  sub zmMemRead { return $analysing; }
  # The daemon only acts on the succeed_on-th request.
  sub zmMonitorSuspend { $calls++; $analysing = 1 if $calls >= $succeed_on; }
  sub zmMonitorResume { $calls++; $analysing = 2 if $calls >= $succeed_on; }
}

use ZoneMinder::Monitor;
{ no warnings 'redefine'; *ZoneMinder::Monitor::usleep = sub ($) {}; }

my $failures = 0;
sub check {
  my ($name, $got, $want) = @_;
  if ($got eq $want) { print "ok - $name\n"; }
  else { $failures++; print "FAIL - $name\n  got:  $got\n  want: $want\n"; }
}

my $m = bless { Capturing => 'Always', Analysing => 'Always' }, 'ZoneMinder::Monitor';

foreach my $case ([suspendMotionDetection => 2, 1], [resumeMotionDetection => 1, 2]) {
  my ($method, $start, $end) = @$case;
  foreach my $try (1, 50, 51) {
    ($analysing, $calls, $succeed_on, $invalidated) = ($start, 0, $try, 0);
    $m->$method();
    check("$method succeeding on attempt $try ".($try > 50 ? 'is reported failed' : 'is not reported failed'),
      $invalidated // 0, $try > 50 ? 1 : 0);
  }
}
exit($failures ? 1 : 0);
