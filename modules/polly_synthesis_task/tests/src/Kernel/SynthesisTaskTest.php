<?php

declare(strict_types=1);

namespace Drupal\Tests\polly_synthesis_task\Kernel;

use Drupal\polly\SynthesisTask\TaskStatus;
use Drupal\polly_synthesis_task\Entity\SynthesisTask;
use Prophecy\Argument;
use Psr\Log\LogLevel;

/**
 * Tests SynthesisTask entities.
 */
class SynthesisTaskTest extends PollySynthesisTaskKernelTestBase {

  /**
   * Performs a basic test of creating a task from its payload.
   */
  public function testCreateFromPayload(): void {
    $payload = $this->getSynthesisTaskPayload();
    $task = $this->createFromPayload($payload);
    $this->assertSame(TaskStatus::Scheduled, $task->getStatus());
    $this->assertSame('mp3', $task->getOutputFormat());
    $this->assertSame($payload['TaskId'], $task->getTaskId());
    $this->assertSame($payload['OutputUri'], $task->getOutputUri());

    $this->assertSame(json_encode($payload), $task->payload->value);
  }

  /**
   * Tests errors from missing data when creating synthesis tasks.
   *
   * @param array<mixed> $payload
   *   The item payload.
   * @param array $hashes
   *   The request hashes.
   *
   * @dataProvider createFromPayloadMissingData
   */
  public function testCreateFromPayloadMissingData(array $payload, array $hashes): void {
    $this->expectException(\InvalidArgumentException::class);
    SynthesisTask::createFromPayload($payload, $hashes);
  }

  public function createFromPayloadMissingData(): iterable {
    $payload = $this->getSynthesisTaskPayload();

    // Missing hashes.
    yield [$payload, []];
    yield [$payload, ['content' => 'd04a25c7b8953c41eed31c8f2cbd10bfdbb7d3935875e7a39e2feebc4847cf44']];
    yield [$payload, ['content' => 'd04a25c7b8953c41eed31c8f2cbd10bfdbb7d3935875e7a39e2feebc4847cf44', 'request' => '']];
    yield [$payload, ['request' => 'd04a25c7b8953c41eed31c8f2cbd10bfdbb7d3935875e7a39e2feebc4847cf44']];
    yield [$payload, ['content' => '', 'request' => 'd04a25c7b8953c41eed31c8f2cbd10bfdbb7d3935875e7a39e2feebc4847cf44']];

    // Missing payload fields.
    $required = [
      'OutputUri',
      'TaskStatus',
      'TaskId',
      'OutputFormat',
    ];
    $hashes = [
      'content' => 'd04a25c7b8953c41eed31c8f2cbd10bfdbb7d3935875e7a39e2feebc4847cf44',
      'request' => '4f29119cc3185fdeeffd4d9ee715441d6140416c799f46f2fb168946889400d8',
    ];
    foreach ($required as $to_exclude) {
      yield [array_diff_key($payload, [$to_exclude => NULL]), $hashes];
    }
  }

  /**
   * Tests S3 objects are deleted with entities.
   */
  public function testAutoDelete(): void {
    $payload = $this->getSynthesisTaskPayload();
    $task = $this->createFromPayload($payload);

    $this->s3Client->deleteObjects([
      'Bucket' => 'bucket',
      'Delete' => [
        'Objects' => [
          ['Key' => "prefix/file.{$task->getTaskId()}.mp3"],
        ]
      ]
    ])->shouldBeCalledOnce();

    $this->config('polly_synthesis_task.settings')
      ->set('auto_delete_s3_object', TRUE)
      ->save();

    $task->save();
    $task->delete();
  }

  /**
   * Tests S3 objects aren't deleted when not configured.
   */
  public function testAutoDeleteNotConfigured(): void {
    $payload = $this->getSynthesisTaskPayload();
    $task = $this->createFromPayload($payload);

    $this->s3Client->deleteObjects()->shouldNotBeCalled();

    $this->config('polly_synthesis_task.settings')
      ->set('auto_delete_s3_object', FALSE)
      ->save();

    $task->save();
    $task->delete();
  }

  /**
   * Tests failures in autodelete.
   *
   * Any exceptions should be caught and a message logged.
   */
  public function testAutoDeleteFailure(): void {
    $payload = $this->getSynthesisTaskPayload();
    $payload['OutputUri'] = 'invalid url';
    $task = $this->createFromPayload($payload);

    $this->s3Client->deleteObjects(Argument::cetera())->shouldNotBeCalled();
    $this->loggers['polly_synthesis_task']->log(LogLevel::ERROR, Argument::cetera())
      ->shouldBeCalledOnce();

    $this->config('polly_synthesis_task.settings')
      ->set('auto_delete_s3_object', TRUE)
      ->save();

    $task->save();
    $task->delete();
  }

}
