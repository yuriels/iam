<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

send_security_headers();
start_session();

(new Iam\Application(csp_nonce()))->run();
