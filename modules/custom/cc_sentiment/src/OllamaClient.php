<?php

namespace Drupal\cc_sentiment;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * Client HTTP per a l'API /api/generate d'Ollama.
 *
 * Llegeix la configuració a cada crida, de manera que un canvi al panell
 * (URL o model) s'aplica al moment, sense buidar la memòria cau.
 */
class OllamaClient {

  public function __construct(
    protected ClientInterface $httpClient,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Envia un prompt a Ollama i retorna el text de la resposta.
   *
   * @param string $prompt
   *   Prompt complet, amb les variables ja substituïdes.
   * @param array|null $format
   *   Esquema JSON opcional de la resposta (sortida estructurada d'Ollama).
   *   S'usa a l'anàlisi per obligar el model a triar una etiqueta de la llista.
   * @param float $temperature
   *   Temperatura del model: com més baixa, més previsible és la resposta.
   *
   * @return string
   *   El camp "response" de l'API, sense el bloc <think>…</think>.
   *
   * @throws \Drupal\cc_sentiment\OllamaException
   *   Si hi ha un error de xarxa o la resposta no té el format esperat.
   */
  public function generate(string $prompt, ?array $format = NULL, float $temperature = 0.2): string {
    $config = $this->configFactory->get('cc_sentiment.settings');
    $url = $config->get('api_url');
    $model = $config->get('model');

    // Cos de la petició: sense streaming (una sola resposta JSON), sense
    // "pensament" del model i amb temperatura baixa perquè sigui estable.
    $body = [
      'model' => $model,
      'prompt' => $prompt,
      'stream' => FALSE,
      'think' => FALSE,
      'options' => ['temperature' => $temperature],
    ];
    if ($format !== NULL) {
      $body['format'] = $format;
    }

    try {
      $response = $this->httpClient->request('POST', $url, [
        'json' => $body,
        'timeout' => 90,
        'connect_timeout' => 5,
      ]);
    }
    catch (GuzzleException $e) {
      $this->logger->error("Error de connexió amb Ollama (@url): @msg", ['@url' => $url, '@msg' => $e->getMessage()]);
      throw new OllamaException("No s'ha pogut connectar amb Ollama: " . $e->getMessage(), 0, $e);
    }

    $data = json_decode((string) $response->getBody(), TRUE);
    if (!is_array($data) || !isset($data['response']) || !is_string($data['response'])) {
      $this->logger->error("Resposta d'Ollama sense el camp response (model @model).", ['@model' => $model]);
      throw new OllamaException("La resposta d'Ollama no té el format esperat.");
    }

    // Alguns models qwen3 afegeixen el raonament entre <think> i </think>.
    $text = preg_replace('#<think>.*?</think>#s', '', $data['response']);
    return trim($text);
  }

}
