<?php
echo "INI File: " . php_ini_loaded_file() . "<br>";
echo "ZIP loaded: " . (extension_loaded('zip') ? 'YES' : 'NO') . "<br>";
echo "OPcache loaded: " . (extension_loaded('opcache') ? 'YES' : 'NO');