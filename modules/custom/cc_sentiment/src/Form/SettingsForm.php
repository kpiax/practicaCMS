<?php

namespace Drupal\cc_sentiment\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Panell de configuració del mòdul (/admin/config/services/cc-sentiment).
 *
 * Llegeix i desa la configuració cc_sentiment.settings: sentiments, URL de
 * l'API, model i els dos prompts.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * Nom de l'objecte de configuració que edita el formulari.
   */
  const CONFIG_NAME = 'cc_sentiment.settings';

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'cc_sentiment_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::CONFIG_NAME];
  }

  /**
   * {@inheritdoc}
   *
   * Construeix el formulari amb els valors actuals de la configuració.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(self::CONFIG_NAME);

    $form['sentiments'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Sentiments'),
      '#description' => $this->t('Etiquetes que pot retornar la IA, una per línia.'),
      // A la configuració és una llista; al formulari, una etiqueta per línia.
      '#default_value' => implode("\n", $config->get('sentiments') ?? []),
      '#rows' => 6,
      '#required' => TRUE,
    ];

    $form['api_url'] = [
      '#type' => 'url',
      '#title' => $this->t("URL de l'API d'Ollama"),
      '#description' => $this->t('Per exemple: http://ollama:11434/api/generate'),
      '#default_value' => $config->get('api_url'),
      '#required' => TRUE,
    ];

    $form['model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Model'),
      '#description' => $this->t("Nom del model d'Ollama, per exemple qwen3:0.6b."),
      '#default_value' => $config->get('model'),
      '#required' => TRUE,
    ];

    $form['prompt_sentiment'] = [
      '#type' => 'textarea',
      '#title' => $this->t("Prompt d'anàlisi de sentiment"),
      '#description' => $this->t('Ha de contenir {llista_sentiments} i {text_usuari}.'),
      '#default_value' => $config->get('prompt_sentiment'),
      '#rows' => 10,
      '#required' => TRUE,
    ];

    $form['prompt_response'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Prompt de resposta'),
      '#description' => $this->t('Ha de contenir {sentiment} i {text_usuari}.'),
      '#default_value' => $config->get('prompt_response'),
      '#rows' => 12,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * Comprova la URL, el model i que els prompts tinguin les variables.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    if (!$this->parseSentiments($form_state->getValue('sentiments'))) {
      $form_state->setErrorByName('sentiments', $this->t('Cal indicar almenys un sentiment.'));
    }

    $url = trim((string) $form_state->getValue('api_url'));
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
      $form_state->setErrorByName('api_url', $this->t("La URL de l'API no és vàlida."));
    }

    if (trim((string) $form_state->getValue('model')) === '') {
      $form_state->setErrorByName('model', $this->t('El model no pot estar buit.'));
    }

    $required = [
      'prompt_sentiment' => ['{llista_sentiments}', '{text_usuari}'],
      'prompt_response' => ['{sentiment}', '{text_usuari}'],
    ];
    foreach ($required as $field => $placeholders) {
      $value = (string) $form_state->getValue($field);
      foreach ($placeholders as $placeholder) {
        if (!str_contains($value, $placeholder)) {
          $form_state->setErrorByName($field, $this->t('El prompt ha de contenir @p.', ['@p' => $placeholder]));
        }
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * Desa els valors a cc_sentiment.settings.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config(self::CONFIG_NAME)
      ->set('sentiments', $this->parseSentiments($form_state->getValue('sentiments')))
      ->set('api_url', trim($form_state->getValue('api_url')))
      ->set('model', trim($form_state->getValue('model')))
      ->set('prompt_sentiment', $form_state->getValue('prompt_sentiment'))
      ->set('prompt_response', $form_state->getValue('prompt_response'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * Converteix el text del textarea en una llista d'etiquetes.
   *
   * Una etiqueta per línia, en minúscules, sense espais, buits ni duplicats.
   */
  protected function parseSentiments(?string $text): array {
    $lines = preg_split('/\R/u', (string) $text);
    $lines = array_map(fn($line) => mb_strtolower(trim($line)), $lines);
    return array_values(array_unique(array_filter($lines, fn($line) => $line !== '')));
  }

}
