# 🧭 Vision & Product Scope

## Therapist Management System (Physiotherapy – SaaS)

---

## 1. Vision Statement

This project is a SaaS-based therapist management system, initially focused on physiotherapists, designed to replace fragmented, unsafe, and inefficient workflows such as paper files, WhatsApp messages, and unstructured cloud storage.

**Long-term Vision:** Provide a single, unified platform that supports multiple therapist specializations (physiotherapy, nutrition, psychology, etc.) while maintaining strict data security, scalability, and professional-grade software standards.

---

## 2. Product Overview

### 2.1 Product Nature

- **Type:** SaaS (Software as a Service)
- **Deployment Model:** Cloud-hosted
- **Audience:** Medical professionals (starting with physiotherapists)
- **Orientation:** Doctor-focused rather than clinic-centric
- **Scalability Goal:** From individual doctors → regional → multi-country (Gulf later)

### 2.2 Core Problem Being Solved

The system addresses the following real-world issues faced by physiotherapists:

- Patient records stored in paper files
- Medical documents scattered across WhatsApp, personal phones, and Google Drive
- No structured patient history
- No centralized, auditable, secure medical record system
- High risk of data loss, privacy breaches, and inefficiency

### 2.3 Product Scope (What the System Is)

The system provides physiotherapists with tools to:

- Manage patients and their medical records
- Store and organize medical documents securely
- Track notes, assessments, and follow-ups
- Maintain a clear, structured history per patient
- Work within a role-based, auditable environment

**Note:** This system is not just a file storage solution — it is a medical workflow platform.

### 2.4 Explicit Out-of-Scope (v1)

To protect focus and prevent scope creep, the following are explicitly excluded from version 1:

- ❌ Video calls / telemedicine
- ❌ AI-based diagnosis or recommendations
- ❌ Automated exercise generation
- ❌ Online payments or insurance billing
- ❌ Patient self-service portals or logins

*These may be considered in later phases.*

---

## 3. Market & Target Users

### 3.1 Target Market

- **Initial Market:** Lebanon
- **Future Expansion:** Gulf countries
- **Languages Supported:**
  - English
  - Arabic
- **Regulatory Mindset:** Medical-grade confidentiality and legal sensitivity (HIPAA-like mindset, even if not formally certified in v1)

### 3.2 Users & Roles

#### Active Roles (v1)

**Admin**
- System-level management
- Tenant oversight
- Global configuration

**Doctor (Physiotherapist)**
- Primary user
- Owns data
- Manages patients, documents, notes

**Receptionist**
- Limited access
- Administrative support (appointments, basic data entry)

#### Excluded (v1)

- **Patient login or portal** — Patients exist only as records, not system users.

### 3.3 Ownership & Subscription Model

- **Subscription Owner:** Doctor
- Each doctor operates independently within the system
- Clinics may be introduced later as a higher-level grouping, but doctor ownership is primary

---

## 4. Technical Architecture

### 4.1 Tenant Model

- **Architecture:** Single database, multi-tenant
- **Data Isolation:** Enforced at application level
- **Scope:** Every relevant model is scoped to a tenant (doctor)
- **Benefits:** Ensures scalability, cost efficiency, and maintainability

### 4.2 Architecture Philosophy

- Enterprise-grade from day one
- No shortcuts justified by "MVP"
- Clean, scalable architecture even if features are limited

### 4.3 Multi-Specialization Vision

The system will later support:

- Physiotherapists
- Nutritionists
- Psychologists
- Other therapist specializations

**Implementation Approach:**
- All specializations use the same core system
- Enable/disable features via configuration or modules
- No separate systems per specialization

---

## 5. Data & Security

### 5.1 Document & Data Management

**Supported Document Types:**
- PDFs (reports, referrals, scans)
- Images (X-rays, MRIs, photos)
- Structured notes (clinical notes, observations)

**Storage:**
- Cloud object storage (S3-compatible)
- No local disk storage
- Secure access with controlled permissions

### 5.2 Legal & Compliance Philosophy

- The system is built with medical data sensitivity as a core assumption
- All data is treated as confidential
- Access is role-based and auditable
- Security and privacy are non-negotiable, even in early versions

---

## 6. Team & Constraints

### 6.1 Team Constraints

- **Team Size:** 2 developers
- **Skill Level:** Mid-level
- **Architecture must balance:**
  - Professional standards
  - Maintainability
  - Realistic delivery speed

### 6.2 Non-Negotiable Engineering Constraints

These rules apply to all code and decisions:

- ✅ Clean, readable, maintainable code
- ✅ No hacks or temporary shortcuts
- ✅ Strict role-based access control
- ✅ Audit logs for all critical actions
- ✅ No breaking changes without migration paths
- ✅ Decisions must favor long-term stability over short-term speed

---

## 7. Governance & Principles

### 7.1 Decision Authority

Once documented here:

- These constraints are binding
- New features must align with this document
- Any deviation requires explicit team agreement and documentation update

### 7.2 Guiding Principle

**Decide first → then code**

This document exists to ensure the system grows with intent, not chaos.

### 7.3 Living Document

This file may evolve, but:

- Changes must be intentional
- Changes must be discussed
- Changes must be documented

---

## 8. Success Metrics

### 8.1 Success Definition (Early Stage)

The system is successful when a physiotherapist can:

- Fully abandon paper files
- Never use WhatsApp for patient records
- Trust the system as the single source of truth
- Operate confidently knowing data is secure and traceable

---

## 9. Final Statement

**This project is not a demo, not a toy, and not a quick CRUD app.**

**It is the foundation of a professional medical SaaS platform.**
