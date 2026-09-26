<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefAlreadyReadyException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentContextUnavailableException;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use App\Core\AgenticAi\Services\CaseAgentBriefGenerator;
use Throwable;

final class GenerateCaseAgentBriefAction
{
    public function __construct(
        private readonly LoadCaseAgentContextAction $loadCaseAgentContextAction,
        private readonly CaseAgentBriefGenerator $generator,
        private readonly CaseAgentBriefRepository $briefRepository,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    public function execute(LoadCaseAgentContextData $data): void
    {
        $brief = $this->briefRepository->findOwnedForTherapist(
            $data->caseId,
            $data->actingTherapistId,
        );

        if ($brief === null) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        if ($brief->status === CaseAgentBriefStatus::Ready) {
            throw new CaseAgentBriefAlreadyReadyException;
        }

        $this->debugLogger->event('generate.start', [
            'brief' => (int) $brief->id,
            'case' => $data->caseId,
            'patient' => $data->patientId,
            'therapist' => $data->actingTherapistId,
        ]);

        try {
            $context = $this->loadCaseAgentContextAction->execute($data);
            $result = $this->generator->generate($context, (int) $brief->id, $data->actingTherapistId);
            $this->briefRepository->markReady(
                $brief,
                $result->safetyAttention,
                $result->attachedDocumentNames,
                $result->toolCalls,
                $result->markdown,
                $result->sections,
                $result->context,
            );
            $this->debugLogger->event('generate.stored', [
                'brief' => (int) $brief->id,
                'case' => $data->caseId,
                'section_count' => count($result->sections['en'] ?? []) + count($result->sections['ar'] ?? []),
                'document_count' => count($result->attachedDocumentNames),
            ]);
        } catch (CaseAgentBriefAlreadyReadyException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->debugLogger->event('generate.failed', [
                'brief' => (int) $brief->id,
                'case' => $data->caseId,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $this->briefRepository->markFailed($brief, $this->failedMessage($exception));

            throw $exception instanceof CaseAgentBriefCannotGenerateException
                ? $exception
                : new CaseAgentBriefCannotGenerateException($this->failedMessage($exception));
        }
    }

    private function failedMessage(Throwable $exception): string
    {
        if ($exception instanceof CaseAgentBriefCannotGenerateException) {
            return $exception->getMessage();
        }

        if ($exception instanceof CaseAgentContextUnavailableException) {
            return 'The case brief could not load this case.';
        }

        return 'The case brief could not be generated. Try again.';
    }
}
