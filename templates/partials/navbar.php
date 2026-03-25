<?php
/**
 * templates/partials/navbar.php
 * Navbar centralizado que usa pwa-nav.php
 */

if (!isset($currentPage)) $currentPage = '';
if (!isset($auth)) $auth = Auth::getInstance();

include __DIR__ . '/../../includes/pwa-nav.php';
