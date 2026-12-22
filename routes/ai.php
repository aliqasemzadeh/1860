<?php

use App\Mcp\Servers\CatalogServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', CatalogServer::class)
    ->middleware('throttle:60,1');
