<?php

// One limiter consumption in a fresh PHP process (used by the parallel-process test).
// usage: php tests/bin/consume-mail-limiter.php <client-ip> <email>   prints Y (accepted) or N (refused)

use App\Kernel;
use App\Security\MailRouteLimiter;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

$kernel = new Kernel('test', true);
$kernel->boot();
$limiter = $kernel->getContainer()->get('test.service_container')->get(MailRouteLimiter::class);
$request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $argv[1]]);

echo $limiter->accept($request, $argv[2], MailRouteLimiter::RESET) ? 'Y' : 'N';
