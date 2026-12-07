<?php
use App\Mcp\ParentFeeServer;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

Mcp::oauthRoutes();
Mcp::web('/mcp/customer', ParentFeeServer::class)
    ->middleware(['auth:api', CheckToken::using('mcp:use'), 'can:use-family-fees', 'throttle:45,1']);
