# Chatbot — project structure

Where TheraLink Copilot (physio AI assistant) lives today.

```
therapist-system/
│
├── config/
│   └── ai-assistant.php                          # Feature flags, Gemini, routing thresholds
│
├── bootstrap/
│   └── providers.php                             # Registers AiAssistantServiceProvider
│
├── app/
│   ├── Domains/AiAssistant/                      # Domain (DDD)
│   │   ├── AiAssistantServiceProvider.php        # Bindings + capability map
│   │   ├── Actions/
│   │   │   └── RouteCopilotMessageAction.php     # Entry action (UI → orchestrator)
│   │   ├── Orchestrator/
│   │   │   └── AiOrchestrator.php                # Routes intent → capability
│   │   ├── Enums/
│   │   │   ├── CopilotCapability.php
│   │   │   ├── RejectCode.php                    # Phase A reject taxonomy codes
│   │   │   └── RejectCapabilitySource.php        # Phase D analytics source
│   │   ├── Capabilities/
│   │   │   ├── Database/
│   │   │   │   ├── DatabaseCapability.php
│   │   │   │   ├── DatabaseSystemPrompt.php
│   │   │   │   └── DatabaseToolRegistry.php
│   │   │   ├── UiHelpCapability.php
│   │   │   ├── MedicalCapability.php
│   │   │   ├── RejectCapability.php              # Soft welcome + RefusalCopy + refuse()
│   │   │   └── Reject/
│   │   │       └── RefusalCopy.php               # Phase B EN refusal templates
│   │   ├── Support/
│   │   │   ├── GeminiInteractionsClient.php
│   │   │   ├── OpenRouterChatClient.php
│   │   │   ├── ParseCapabilityRoute.php          # Shared router JSON parse + prompt
│   │   │   ├── DetectJailbreakIntent.php         # Phase E early refuse(Jailbreak)
│   │   │   ├── DetectBulkExportIntent.php        # Database → refuse(OtherOfftopic)
│   │   │   ├── DetectMutationIntent.php          # Database → refuse(Mutation)
│   │   │   ├── DetectUnapprovedMedicalIntent.php # Medical → refuse(UnapprovedMedical)
│   │   │   ├── AiAssistantRateLimiter.php        # Phase E 40/min send quota
│   │   │   ├── ToolAuth.php
│   │   │   ├── ToolPayloadRedactor.php
│   │   │   └── CopilotPageContext.php
│   │   ├── Interface/
│   │   │   ├── Services/ …
│   │   │   └── Tools/IAiTool.php
│   │   ├── Tools/
│   │   │   └── Statistics/PatientCountTool.php   # V1 slice 1
│   │   ├── DTO/
│   │   │   ├── CapabilityRouteResult.php         # capability + confidence + rejectCode
│   │   │   ├── CopilotMessageData.php
│   │   │   ├── CopilotTurnData.php
│   │   │   ├── CopilotPageContextData.php
│   │   │   ├── ToolCallData.php
│   │   │   ├── ToolExecutionContext.php
│   │   │   └── …
│   │
│   ├── Livewire/
│   │   └── AiAssistantWidget.php                 # Chat shell (send, access, mode)
│   │
│   └── Providers/Filament/
│       └── PhysioPanelProvider.php               # Mounts widget + page marker on physio panel
│
├── resources/views/
│   ├── livewire/
│   │   └── ai-assistant-widget.blade.php         # Panel UI (messages, typing, stream)
│   └── filament/physio/
│       ├── ai-assistant-widget-mount.blade.php   # Livewire mount hook
│       ├── ai-assistant-page-marker.blade.php    # Current-page context for mode
│       └── pages/partials/
│           └── subscription-ai-addon-section.blade.php  # Physio buys/cancels AI addon
│
├── public/css/filament/Physio/
│   └── ai-assistant-widget.css                   # Chat widget styles
│
├── resources/views/filament/admin/TherapistPage/partials/
│   └── therapist-ai-addon-section.blade.php      # Admin activates/cancels AI addon
│
├── tests/
│   ├── Feature/Livewire/
│   │   ├── AiAssistantWidgetAccessTest.php
│   │   └── AiAssistantWidgetOrchestratorTest.php
│   └── Unit/Domains/AiAssistant/
│       ├── Orchestrator/AiOrchestratorTest.php
│       ├── Orchestrator/RoutingGoldOrchestratorTest.php  # Phase G gold + G1
│       ├── Orchestrator/routing_gold_set.php     # Phase C gold labels
│       ├── Orchestrator/routing_g1_sample.php    # Phase G1 sample
│       ├── Support/GeminiInteractionsClientTest.php
│       ├── Support/ParseCapabilityRouteTest.php
│       ├── Support/PhaseESecurityTest.php
│       ├── Capabilities/RejectCapabilityTest.php
│       └── Enums/
│           ├── CopilotCapabilityTest.php
│           └── RejectCodeTest.php
│
└── docs/[08] Sweid/[14] Chatbot/                 # Plans + this map
    ├── folder-structure.md                       # ← you are here
    ├── [1] database capabil/
    │   ├── [1] database-capability-prep-plan.md
    │   ├── database-capability-inventory.md      # Phase A
    │   ├── v1-tool-catalog.md                    # Phase B frozen contracts
    │   ├── database-capability-security.md       # Phase C auth / redaction / PHI logs
    │   ├── database-capability-runtime-flow.md   # Phase D sequence / DTO / tool loop
    │   └── tool-schemas/                         # Phase B input JSON Schemas
    ├── The general plan of collecting.md
    ├── the mian goal lock.md
    ├── [2] ui-help-capability-prep-plan.md
    ├── [3] medical-knowledge-capability-prep-plan.md
    └── [4] rejection/
        ├── [4] reject-capability-prep-plan.md
        ├── reject-taxonomy.md                    # Phase A signed-off codes + ambiguity
        ├── reject-refusal-copy.md                # Phase B frozen EN templates
        ├── reject-routing-gold-set.md            # Phase C labeled routing examples
        └── reject-capability-acceptance.md       # Phase G2 manual acceptance
```

## Quick map

| Concern | Path |
|--------|------|
| Domain / routing / Gemini | `app/Domains/AiAssistant/` |
| Reject taxonomy codes | `Enums/RejectCode.php` + `docs/.../[4] rejection/reject-taxonomy.md` |
| Reject refusal copy | `Capabilities/Reject/RefusalCopy.php` + `reject-refusal-copy.md` |
| Reject routing gold set | `docs/.../[4] rejection/reject-routing-gold-set.md` + `tests/.../routing_gold_set.php` |
| Reject acceptance (G2/G3) | `reject-capability-acceptance.md` + `RoutingGoldOrchestratorTest` |
| Downstream refuse API | `RejectCapability::refuse()` + intent detectors (mutation / medical / jailbreak / bulk export) |
| Copilot send rate limit | `AiAssistantRateLimiter` — `ai-assistant.rate_limit_per_minute` (default 40) |
| Chat UI (Livewire) | `app/Livewire/AiAssistantWidget.php` |
| Chat Blade | `resources/views/livewire/ai-assistant-widget.blade.php` |
| Chat CSS | `public/css/filament/Physio/ai-assistant-widget.css` |
| Panel wiring | `PhysioPanelProvider` + `ai-assistant-*-*.blade.php` |
| Config | `config/ai-assistant.php` |
| Addon (physio / admin) | subscription + therapist-details partials |
| Tests | `tests/{Feature/Livewire,Unit/Domains/AiAssistant}/` |
