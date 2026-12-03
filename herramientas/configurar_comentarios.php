<?php

/**
 * @file
 * Ajustes del sitio Drupal para los comentarios de los artículos.
 *
 * No forman parte del módulo cc_sentiment: son configuración del sitio que
 * hace falta para que los clientes puedan comentar desde la web.
 * Se puede ejecutar varias veces sin problema.
 *
 * Uso (dentro del contenedor, como www-data, después de
 * "drush recipe core/recipes/article_comment" y "drush en cc_sentiment"):
 *   drush php:script configurar_comentarios.php
 */

use Drupal\field\Entity\FieldConfig;

// 1. Cuadro de texto normal en los comentarios: el formato «HTML restringit»
// no usa el editor CKEditor 5, que en Firefox no mostraba el cuadro de texto.
$body = FieldConfig::loadByName('comment', 'comment', 'comment_body');
$body->setSetting('allowed_formats', ['restricted_html']);
$body->setLabel('Comentari');
$body->save();

// 2. Formulario de comentarios en una página propia: así el enlace
// «Afegeix un nou comentari» lleva directamente a los campos.
$comments = FieldConfig::loadByName('node', 'article', 'comment');
$comments->setSetting('form_location', FALSE);
$comments->setLabel('Comentaris');
$comments->save();

// 3. Textos del frontal que Drupal no trae traducidos al catalán.
$storage = \Drupal::service('locale.storage');
$traducciones = [
  'Add new comment to %label' => 'Afegeix un comentari a %label',
  'Comments' => 'Comentaris',
  'Replies' => 'Respostes',
  'More actions' => 'Més accions',
  'Sticky header' => 'Capçalera fixa',
];
foreach ($traducciones as $original => $traduccion) {
  $string = $storage->findString(['source' => $original, 'context' => '']);
  if (!$string) {
    $string = $storage->createString(['source' => $original, 'context' => ''])->save();
  }
  $storage->createTranslation([
    'lid' => $string->lid,
    'language' => 'ca',
    'translation' => $traduccion,
    'customized' => 1,
  ])->save();
}
_locale_invalidate_js('ca');

// 4. Permisos de comentarios.
user_role_grant_permissions('authenticated', ['access comments', 'post comments', 'edit own comments', 'skip comment approval']);
user_role_grant_permissions('anonymous', ['access comments']);

echo "Comentaris configurats.\n";
