<?php
// OptimAI Configuration
define('APP_NAME', 'OptimAI');
define('APP_VERSION', '2.0.0');
define('MAX_HTML_BYTES', 153600);      // 150KB parse limit per page
define('FETCH_TIMEOUT', 15);           // legacy compat — seconds per request
define('CONNECT_TIMEOUT', 5);          // legacy compat — seconds to connect

// Crawl Engine Configuration
define('CRAWL_MAX_PAGES', 50);                // max pages per crawl
define('CRAWL_MAX_DEPTH', 3);                 // max link depth from homepage
define('CRAWL_MAX_TIME', 300);                // max crawl duration in seconds
define('CRAWL_MAX_CONCURRENT', 5);            // max concurrent requests
define('CRAWL_REQUEST_TIMEOUT', 10);          // per-request timeout in seconds
define('CRAWL_CONNECT_TIMEOUT', 5);           // per-request connect timeout
define('CRAWL_DELAY_MS', 200);                // delay between requests in ms
define('CRAWL_USER_AGENT', 'OptimAIBot/2.0 (SEO+GEO Analyzer)');

// Scrapling Configuration
define('SCRAPLING_ENABLED', false);           // optional Python bridge; native Guzzle fetcher is the default
define('SCRAPLING_SERVER_URL', 'http://127.0.0.1:8199'); // Scrapling bridge URL

// AI Generation (Gemini)
define('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1beta/models/');
