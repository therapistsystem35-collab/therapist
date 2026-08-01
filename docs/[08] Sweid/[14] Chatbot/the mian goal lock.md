# Therapist Copilot Architecture Decision (v1)

> **Status:** Accepted
> **Date:** August 2026
> **Project:** Therapist Management System (Laravel + Livewire + Filament + PostgreSQL)

---

# Purpose

The Therapist Copilot is **not** a general AI chatbot.

Its purpose is to assist therapists while using the Therapist Management System by answering questions related only to the application and its data.

The assistant should behave as a **domain-specific copilot**, not as ChatGPT.

---

# Design Principles

* Keep the scope narrow.
* Use the simplest architecture that solves today's problems.
* Avoid unnecessary technologies (RAG, vector databases, autonomous agents) until a real need exists.
* Every response must come from a trusted source:

  * Database
  * Application metadata
  * Curated medical knowledge
* If a request is outside the supported scope, politely refuse to answer.

---

# Supported Capabilities

## 1. Database Assistant

Purpose:

Answer questions about data stored inside the Therapist Management System.

Examples:

* How many active patients do I have?
* Show Ahmed's diagnosis.
* Which patients missed their appointments this week?
* What is this patient's treatment plan?
* Calculate this month's attendance rate.

Implementation:

* OpenAI Responses API
* Tool Calling
* Laravel Services / Actions
* PostgreSQL

Notes:

* The LLM never generates SQL.
* The LLM never accesses the database directly.
* Every query goes through predefined Laravel tools.

---

## 2. UI Assistant

Purpose:

Help therapists navigate and use the application.

Examples:

* How do I create a new case?
* Where can I generate a report?
* How do I edit an exercise?
* Where is the appointment calendar?

Implementation:

* Tool Calling
* Searchable application metadata

The assistant searches structured UI metadata rather than documentation.

Example metadata:

```json
{
  "feature": "Create Case",
  "page": "Patient Details",
  "route": "/patients/{id}",
  "steps": [
    "Open Patients",
    "Select the patient",
    "Scroll to Injury Cases",
    "Click Add Case"
  ]
}
```

No RAG is required.

---

## 3. Medical Knowledge Assistant

Purpose:

Answer limited medical questions related to the clinic's supported specialties.

Examples:

* Explain tennis elbow.
* What is lumbar radiculopathy?
* What exercises are commonly used after ACL reconstruction?

Implementation (Version 1):

* Curated knowledge base
* Structured JSON/Markdown files
* No RAG

Future:

If the medical knowledge grows significantly (many documents, PDFs, protocols), this capability may migrate to a RAG architecture.

---

## 4. Out-of-Scope Requests

The assistant must refuse requests unrelated to the Therapist Management System.

Examples:

* Write Laravel code.
* Tell me today's weather.
* Explain cryptocurrency.
* Who won the World Cup?
* Political or legal advice.

Example response:

> I'm designed to assist with the Therapist Management System, patient information, system navigation, and approved medical knowledge. I can't help with unrelated topics.

---

# Architecture

```text
                 Therapist
                     │
                     ▼
             Livewire Chat UI
                     │
                     ▼
             AI Orchestrator
                     │
      ┌──────────────┼──────────────┐
      │              │              │
      ▼              ▼              ▼
 Database       UI Assistant    Medical Knowledge
 Capability      Capability       Capability
      │              │              │
      ▼              ▼              ▼
 Tool Calling   UI Metadata    Knowledge Base
      │
      ▼
 Laravel Services
      │
      ▼
 PostgreSQL
```

---

# AI Orchestrator

The orchestrator is responsible for deciding **which capability should handle the user's request**.

Responsibilities:

* Analyze the user's intent.
* Select the appropriate capability.
* Invoke the required tools.
* Return the final response.

The orchestrator **does not** contain business logic.

---

# Tool Calling Strategy

Every database interaction must be performed through predefined Laravel tools.

Examples:

* `searchPatients()`
* `getPatient()`
* `getDiagnosis()`
* `getAppointments()`
* `calculateAttendance()`
* `getTreatmentPlan()`

Guidelines:

* Never expose SQL generation to the LLM.
* Never allow arbitrary database access.
* Keep tools focused on business operations.

---

# UI Metadata Strategy

Application help is stored as structured metadata.

Each feature should contain:

* Feature name
* Description
* Page
* Route
* Keywords
* Step-by-step instructions

Example:

```yaml
feature: Create Case

page: Patient Details

keywords:
  - case
  - injury
  - diagnosis

steps:
  - Open Patients
  - Select the patient
  - Scroll to Injury Cases
  - Click Add Case
```

This allows the assistant to answer navigation questions without using RAG.

---

# Medical Knowledge Strategy

Version 1:

* Small curated knowledge base.
* Reviewed by the clinic.
* Focus only on supported conditions and treatments.

Version 2 (Optional):

Introduce RAG only when necessary.

Possible sources:

* Clinic protocols
* Rehabilitation guidelines
* Exercise manuals
* Internal documentation

---

# Security Principles

The LLM is **never trusted** with authorization decisions.

Every tool must enforce authorization before returning data.

The assistant only receives information that the authenticated therapist is permitted to access.

The assistant never executes raw SQL.

---

# Technologies

| Component         | Technology             |
| ----------------- | ---------------------- |
| Chat UI           | Livewire               |
| Backend           | Laravel                |
| Admin UI          | Filament               |
| Database          | PostgreSQL             |
| AI                | OpenAI Responses API   |
| AI Interaction    | Tool Calling           |
| UI Help           | Structured Metadata    |
| Medical Knowledge | Curated Knowledge Base |
| RAG               | Not used in Version 1  |

---

# Explicit Non-Goals (Version 1)

The following are intentionally out of scope:

* Autonomous AI agents
* AI-generated SQL
* Vector databases
* Embeddings
* RAG
* Automatic workflow execution
* Creating, updating, or deleting records through AI
* General-purpose conversation

These features may be reconsidered in future versions if justified by real product needs.

---

# Future Roadmap

## Version 1

* Capability router
* Database tool calling
* UI assistant
* Curated medical knowledge
* Strict scope enforcement

## Version 2

* Richer medical knowledge
* RAG (if justified)
* Document search
* PDF understanding

## Version 3

* Optional workflow automation
* Action execution with confirmation
* Voice interface
* Multimodal support

---

# Final Decision

For Version 1 of the Therapist Copilot, the architecture will be based on:

* A lightweight AI Orchestrator that routes requests to capabilities.
* OpenAI Responses API with Tool Calling for database interactions.
* Structured application metadata for UI guidance.
* A curated medical knowledge base for limited clinical questions.
* Strict rejection of requests outside the supported domain.

No RAG, vector database, embeddings, autonomous agents, or AI-generated SQL will be used unless future product requirements clearly justify introducing them.
