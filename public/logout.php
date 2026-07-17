<?php
require __DIR__ . '/lib/bootstrap.php';

mdrive_logout();

header('Location: ' . url('/'));
exit;
