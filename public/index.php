<?php

use App\Http\Application;

require_once __DIR__ . '/../setup.php';

// Middleware und alle Routen: src/Http/Application.php
Application::create()->run();
