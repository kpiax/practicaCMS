<?php

// Configuración de Drupal para la imagen cc-sentiment.
// Todos los valores sensibles se leen de variables de entorno.

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => getenv('DB_HOST') ?: 'db',
  'port' => getenv('DB_PORT') ?: '3306',
  'database' => getenv('DB_NAME') ?: '',
  'username' => getenv('DB_USER') ?: '',
  'password' => getenv('DB_PASSWORD') ?: '',
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
];

$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: '';

$settings['trusted_host_patterns'] = array_values(array_filter(array_map(
  'trim',
  explode(',', getenv('DRUPAL_TRUSTED_HOSTS') ?: '^localhost$')
)));

$settings['config_sync_directory'] = '/opt/drupal/config/sync';
$settings['file_public_path'] = 'sites/default/files';

if (getenv('DRUPAL_REVERSE_PROXY')) {
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = [$_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'];
}

$settings['update_free_access'] = FALSE;
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['entity_update_batch_size'] = 50;
