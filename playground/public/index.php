<?php

use Illuminate\Http\Request;

(require dirname(__DIR__).'/bootstrap.php')->handleRequest(Request::capture());
