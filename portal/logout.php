<?php
require __DIR__ . '/lib/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    logout();
}
redirect('portal/index.php');
