<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/actions.php';
require __DIR__ . '/includes/view.php';

$action = request_action();
$ip = request_ip();
$me = current_user();

handle_request($action, $me, $ip);

$me = current_user();
render_page($me);
