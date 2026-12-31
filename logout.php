<?php
// logout.php
require_once 'config.php';
require_once 'includes.php';

Session::start();

if (Session::isLoggedIn()) {
    Protokoll::ereignis('logout', 'Abmeldung');
}

Session::destroy();
header('Location: login.php');
exit;
