<?php

namespace Drupal\cc_sentiment;

use Drupal\comment\CommentInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Psr\Log\LoggerInterface;

/**
 * Orquestra el procés: guardar → analitzar → respondre → publicar.
 */
class SentimentProcessor {

  /**
   * Longitud màxima del text capturat.
   */
  const MAX_TEXT = 500;

  /**
   * Longitud màxima de la resposta publicada.
   */
  const MAX_REPLY = 200;

  public function __construct(
    protected Connection $database,
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TimeInterface $time,
    protected OllamaClient $ollama,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Punt d'entrada, cridat des de hook_comment_insert().
   */
  public function process(CommentInterface $comment): void {
    if (!$this->applies($comment)) {
      return;
    }

    $text = $this->extractText($comment);
    if ($text === '') {
      return;
    }

    // 1. Guardar el text capturat (estat "pendent").
    $log_id = $this->saveCapture($comment, $text);

    // 2–4. Analitzar, respondre i publicar. Qualsevol error queda registrat
    // i el comentari de l'usuari es manté guardat igualment.
    try {
      $sentiment = $this->analyze($text);
      $this->updateLog($log_id, ['sentiment' => $sentiment]);

      $reply = $this->generateReply($sentiment, $text);
      $this->updateLog($log_id, ['response' => $reply]);

      $this->publishReply($comment, $reply);
      $this->updateLog($log_id, ['status' => 'ok']);
    }
    catch (\Throwable $e) {
      $this->updateLog($log_id, ['status' => 'error']);
      $this->logger->error('Error processant el comentari @cid: @msg', [
        '@cid' => $comment->id(),
        '@msg' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Demana a la IA l'etiqueta de sentiment i la valida contra la llista.
   */
  public function analyze(string $text): string {
    $config = $this->configFactory->get('cc_sentiment.settings');
    $sentiments = $config->get('sentiments') ?: ['neutralitat'];

    $prompt = strtr($config->get('prompt_sentiment'), [
      '{llista_sentiments}' => implode(', ', $sentiments),
      '{text_usuari}' => $text,
    ]);

    // Sortida estructurada: el model ha de retornar {"sentiment": "<etiqueta>"}
    // i l'etiqueta ha de ser una de la llista (enum). Amb qwen3:0.6b això
    // evita que respongui sempre "neutralitat" o amb text sobrant.
    $format = [
      'type' => 'object',
      'properties' => ['sentiment' => ['type' => 'string', 'enum' => $sentiments]],
      'required' => ['sentiment'],
    ];
    $answer = $this->ollama->generate($prompt, $format, 0.0);

    $data = json_decode($answer, TRUE);
    if (is_array($data) && isset($data['sentiment']) && is_string($data['sentiment'])) {
      $answer = $data['sentiment'];
    }
    return $this->matchSentiment($answer, $sentiments);
  }

  /**
   * Converteix la resposta del model en una etiqueta vàlida de la llista.
   *
   * 1) coincidència exacta; 2) la resposta conté alguna etiqueta;
   * 3) si no, "neutralitat" (o la primera etiqueta si no hi és).
   */
  public function matchSentiment(string $answer, array $sentiments): string {
    // Minúscules i fora espais, cometes i signes de puntuació.
    $clean = mb_strtolower($answer);
    $clean = preg_replace('/[\s\p{P}]+/u', '', $clean);

    if (in_array($clean, $sentiments, TRUE)) {
      return $clean;
    }
    foreach ($sentiments as $label) {
      if (str_contains($clean, $label)) {
        return $label;
      }
    }
    return in_array('neutralitat', $sentiments, TRUE) ? 'neutralitat' : reset($sentiments);
  }

  /**
   * Genera la resposta adaptada al sentiment (màxim 200 caràcters).
   */
  public function generateReply(string $sentiment, string $text): string {
    $config = $this->configFactory->get('cc_sentiment.settings');
    $prompt = strtr($config->get('prompt_response'), [
      '{sentiment}' => $sentiment,
      '{text_usuari}' => $text,
    ]);

    $reply = $this->ollama->generate($prompt);
    // Fora espais sobrants i les cometes que de vegades afegeix el model.
    $reply = trim(preg_replace('/\s+/u', ' ', $reply));
    $reply = trim($reply, " \"'«»“”");
    if ($reply === '') {
      throw new OllamaException('La IA ha retornat una resposta buida.');
    }
    return $this->truncateWords($reply, self::MAX_REPLY);
  }

  /**
   * Talla un text a $max caràcters sense partir cap paraula.
   */
  public function truncateWords(string $text, int $max): string {
    if (mb_strlen($text) <= $max) {
      return $text;
    }
    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');
    return rtrim($space !== FALSE ? mb_substr($cut, 0, $space) : $cut, " ,;:-");
  }

  /**
   * Publica la resposta com a comentari fill del comentari original.
   */
  protected function publishReply(CommentInterface $comment, string $reply): void {
    $bot_uid = (int) $this->state->get('cc_sentiment.bot_uid', 0);
    if (!$bot_uid) {
      throw new \RuntimeException("No existeix l'usuari assistent_cc.");
    }

    $this->entityTypeManager->getStorage('comment')->create([
      'entity_type' => $comment->getCommentedEntityTypeId(),
      'entity_id' => $comment->getCommentedEntityId(),
      'field_name' => $comment->getFieldName(),
      'comment_type' => $comment->bundle(),
      // pid = comentari original: la resposta apareix dins del fil.
      'pid' => $comment->id(),
      'uid' => $bot_uid,
      'subject' => 'Resposta automàtica',
      'comment_body' => ['value' => $reply, 'format' => 'plain_text'],
      'status' => $comment->isPublished() ? 1 : 0,
    ])->save();
  }

  /**
   * Actualitza camps d'un registre de cc_sentiment_log.
   */
  protected function updateLog(int $id, array $fields): void {
    $fields['changed'] = $this->time->getCurrentTime();
    $this->database->update('cc_sentiment_log')
      ->fields($fields)
      ->condition('id', $id)
      ->execute();
  }

  /**
   * Decideix si el comentari s'ha de processar.
   *
   * Es descarten les respostes de l'assistent (per evitar un bucle infinit) i
   * els comentaris que no són d'un node de tipus article.
   */
  protected function applies(CommentInterface $comment): bool {
    $bot_uid = (int) $this->state->get('cc_sentiment.bot_uid', 0);
    if ($bot_uid && (int) $comment->getOwnerId() === $bot_uid) {
      return FALSE;
    }

    $entity = $comment->getCommentedEntity();
    return $entity
      && $entity->getEntityTypeId() === 'node'
      && $entity->bundle() === 'article';
  }

  /**
   * Treu el text de comment_body: sense HTML i com a màxim 500 caràcters.
   */
  protected function extractText(CommentInterface $comment): string {
    if (!$comment->hasField('comment_body') || $comment->get('comment_body')->isEmpty()) {
      return '';
    }
    $raw = (string) $comment->get('comment_body')->value;
    $text = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    return mb_substr($text, 0, self::MAX_TEXT);
  }

  /**
   * Insereix el comentari capturat a cc_sentiment_log amb estat "pendent".
   *
   * @return int
   *   Id del registre creat.
   */
  protected function saveCapture(CommentInterface $comment, string $text): int {
    $now = $this->time->getRequestTime();
    return (int) $this->database->insert('cc_sentiment_log')
      ->fields([
        'cid' => (int) $comment->id(),
        'nid' => (int) $comment->getCommentedEntityId(),
        'uid' => (int) $comment->getOwnerId(),
        'text' => $text,
        'status' => 'pendent',
        'created' => $now,
        'changed' => $now,
      ])
      ->execute();
  }

}
