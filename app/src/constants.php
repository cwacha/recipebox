<?php

declare(strict_types=1);

// Filesystem locations shared by configuration and code.

define('BASEDIR', realpath(dirname(__DIR__)));
define('CONFDIR', BASEDIR . '/config');
define('LANGDIR', BASEDIR . '/lang');
define('DEFAULTSDIR', BASEDIR . '/defaults');
define('STATEDIR', BASEDIR . '/var/state');
define('LIBDIR', BASEDIR . '/var/lib');
define('LANGSTATE', STATEDIR . '/lang');
define('SESSIONSDIR', BASEDIR . '/var/sessions');
define('IMAGE_DIR', BASEDIR . '/public/images');
define('UPLOAD_DIR', BASEDIR . '/public/uploads');
