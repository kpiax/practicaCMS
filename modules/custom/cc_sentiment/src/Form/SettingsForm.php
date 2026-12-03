<?php

namespace Drupal\cc_sentiment\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Panell de configuració del mòdul (/admin/config/services/cc-sentiment).
 *
 * Mostra i desa la configuració cc_sentiment.settings: la llista de
 * sentiments, la URL de l'API, el model i els dos prompts.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * Identificador del formulari.
   */
  public function getFormId() {
    return 'cc_sentiment_settings_form';
  }

  /**
   * Configuració que pot modificar aquest formulari.
   */
  protected function getEditableConfigNames() {
    return ['cc_sentiment.settings'];
  }

  /**
   * Camps del formulari, omplerts amb els valors actuals.
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('cc_sentiment.settings');

    $form['sentiments'] = [
      '#type' => 'textarea',
      '#title' => 'Sentiments',
      '#description' => 'Etiquetes que pot retornar la IA, una per línia.',
      // A la configuració és una llista; al formulari, una etiqueta per línia.
      '#default_value' => implode("\n", $config->get('sentiments')),
      '#rows' => 6,
      '#required' => TRUE,
    ];

    $form['api_url'] = [
      '#type' => 'url',
      '#title' => "URL de l'API d'Ollama",
      '#description' => 'Per exemple: http://ollama:11434/api/generate',
      '#default_value' => $config->get('api_url'),
      '#required' => TRUE,
    ];

    $form['model'] = [
      '#type' => 'textfield',
      '#title' => 'Model',
      '#description' => "Nom del model d'Ollama, per exemple qwen3:0.6b.",
      '#default_value' => $config->get('model'),
      '#required' => TRUE,
    ];

    $form['prompt_sentiment'] = [
      '#type' => 'textarea',
      '#title' => "Prompt d'anàlisi de sentiment",
      '#description' => 'Ha de contenir {llista_sentiments} i {text_usuari}.',
      '#default_value' => $config->get('prompt_sentiment'),
      '#rows' => 10,
      '#required' => TRUE,
    ];

    $form['prompt_response'] = [
      '#type' => 'textarea',
      '#title' => 'Prompt de resposta',
      '#description' => 'Ha de contenir {sentiment} i {text_usuari}.',
      '#default_value' => $config->get('prompt_response'),
      '#rows' => 12,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Comprova que els prompts tinguin les variables que necessita el mòdul.
   *
   * La URL i els camps obligatoris ja els comprova Drupal ('#type' => 'url'
   * i '#required').
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $prompt = $form_state->getValue('prompt_sentiment');
    if (!str_contains($prompt, '{llista_sentiments}') || !str_contains($prompt, '{text_usuari}')) {
      $form_state->setErrorByName('prompt_sentiment', 'El prompt ha de contenir {llista_sentiments} i {text_usuari}.');
    }

    $prompt = $form_state->getValue('prompt_response');
    if (!str_contains($prompt, '{sentiment}') || !str_contains($prompt, '{text_usuari}')) {
      $form_state->setErrorByName('prompt_response', 'El prompt ha de contenir {sentiment} i {text_usuari}.');
    }
  }

  /**
   * Desa els valors a cc_sentiment.settings.
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Passem el text del textarea a una llista: una etiqueta per línia,
    // en minúscules i sense línies buides.
    $sentiments = [];
    foreach (explode("\n", $form_state->getValue('sentiments')) as $line) {
      $line = strtolower(trim($line));
      if ($line != '') {
        $sentiments[] = $line;
      }
    }

    $this->config('cc_sentiment.settings')
      ->set('sentiments', $sentiments)
      ->set('api_url', $form_state->getValue('api_url'))
      ->set('model', $form_state->getValue('model'))
      ->set('prompt_sentiment', $form_state->getValue('prompt_sentiment'))
      ->set('prompt_response', $form_state->getValue('prompt_response'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
