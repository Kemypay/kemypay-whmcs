<?php
/**
 * Autoloader of the KemyPay WHMCS module (namespace KemyPayWhmcs\, no Composer needed on the WHMCS server).
 */

spl_autoload_register(static function ($class) {
    $prefix = 'KemyPayWhmcs\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
