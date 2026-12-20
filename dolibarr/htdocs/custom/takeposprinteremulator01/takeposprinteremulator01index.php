<?php
declare(strict_types=1);
require '../../main.inc.php';
if (!$user->admin) { accessforbidden(); }
header('Location: admin/setup.php');
exit;
