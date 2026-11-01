Build the **Responses** feature for my form builder, inspired by the UX and information architecture of Google Forms Responses.

The goal is **not to copy Google's UI visually**. Recreate the same underlying UX principles with our existing design system, components, spacing, typography, colors, and architecture.

## 1. Main Structure

Create a Responses page with a clear header:

- Page title: `Responses`
- Total response count
- Relevant actions/menu on the right
- Main navigation tabs:

```text
Overview | Questions | Submissions
```

Use these names rather than Google's exact labels.

---

## 2. Overview Tab

Purpose:

> Give the form owner a quick understanding of the overall response data.

Display:

### Response overview
- Total submissions
- Optional completion/start metrics if the existing system supports them
- Useful high-level statistics

### Question result cards

Render one card per form question.

Each card should automatically adapt to the question type.

Examples:

**Multiple choice / single select**
- Show answer distribution
- Count per answer
- Percentage per answer
- Appropriate simple chart/bar visualization

**Checkbox / multiple select**
- Show distribution of selected options
- Count and percentage

**Rating / scale**
- Show distribution
- Average if meaningful
- Total responses

**Short text / paragraph**
- Show representative/latest responses
- Provide `View all` or equivalent action
- Do not force an inappropriate chart

Each question card should clearly display:

```text
Question number
Question title
Question type if useful
Response count
Visualization / answer data
Optional "View all"
```

Keep the cards clean and scannable.

---

## 3. Questions Tab

Purpose:

> Analyze one question across all submissions.

Create a question selector/navigation.

Example:

```text
Select question
[ How satisfied are you? ▼ ]
```

Once selected, show:

- Question title
- Question type
- Total answers
- Appropriate visualization/distribution
- All answers for that question
- Search if useful for text responses
- Pagination/virtualization for large datasets

For text questions, display responses as a clean list.

For option-based questions, display distribution and individual answers where appropriate.

The user should never need to open every submission just to understand how people answered one question.

---

## 4. Submissions Tab

Purpose:

> Review complete individual submissions.

Use a two-panel desktop layout where appropriate:

```text
┌────────────────────┬──────────────────────────────┐
│ Submission list    │ Selected submission          │
│                    │                              │
│ John Smith         │ John Smith                   │
│ 2 min ago          │ Submitted 2 min ago          │
│                    │                              │
│ Sarah Adams        │ Name                         │
│ 8 min ago          │ John Smith                   │
│                    │                              │
│ Michael Lee        │ Satisfaction                 │
│ 12 min ago         │ Very satisfied               │
│                    │                              │
│ ...                │ Comment                      │
│                    │ Great experience...           │
└────────────────────┴──────────────────────────────┘
```

On smaller screens, convert this into a list → detail navigation.

### Submission list

Each item should show useful metadata such as:

- Respondent name/email when available
- Submission date/time
- Status if the system supports it
- Optional unread/reviewed state

Include:

- Search
- Filtering
- Sorting
- Pagination or virtualization for large datasets

Suggested controls:

```text
Search submissions...

[All] [Unread] [Reviewed]

Filter
Sort: Newest
```

---

## 5. Individual Submission Detail

When a submission is selected, render the submitted form in a **read-only form-like layout**.

The structure should preserve the original question order:

```text
Question
Answer

Question
Answer

Question
Answer
```

Do not redesign the form into an unrelated table.

The user should immediately understand:

> "This is one person's complete submission."

Provide previous/next navigation:

```text
← Previous        27 of 128        Next →
```

Allow jumping to another submission where appropriate.

---

## 6. Important UX Principle

The same response data should be accessible through three perspectives:

```text
Overview
"What is happening across the whole form?"

Questions
"What did everyone answer to this specific question?"

Submissions
"What did this specific person submit?"
```

Do not mix these responsibilities.

---

## 7. Question-Type-Aware Rendering

Build the response rendering so it is driven by the form's question type.

Do not hardcode one response layout.

For example:

```text
multiple_choice → distribution/chart
checkbox        → multi-selection distribution
rating          → distribution + average
number          → statistics/distribution
short_text      → response list
paragraph       → response list
date            → date distribution/list
```

Reuse the existing question type definitions from the application rather than creating duplicate types.

---

## 8. Visual Design

Follow the existing application design system strictly.

Do NOT introduce a completely new visual language.

Maintain consistency for:

- Typography
- Font sizes
- Font weights
- Colors
- Borders
- Border radius
- Shadows
- Spacing
- Icons
- Buttons
- Inputs
- Cards
- Tabs
- Dropdowns
- Empty states
- Loading states
- Error states

The Responses page should feel like a native part of the application.

Avoid unnecessary decoration.

Prioritize:

**clarity → hierarchy → scanning → interaction → aesthetics**

---

## 9. Responsive Behavior

Desktop:

```text
Header
Tabs
Main content
```

Submissions:

```text
Submission list | Submission detail
```

Mobile:

```text
Header
Tabs / horizontal scrolling tabs
Content

Submission list
      ↓
Submission detail
```

Do not squeeze the desktop two-column layout onto a small screen.

---

## 10. Empty States

Handle cases such as:

- No responses yet
- No search results
- No responses matching filters
- Question has no answers
- Deleted/invalid question
- Loading state
- Error loading responses

Example:

```text
No responses yet

When someone submits this form,
their responses will appear here.
```

Make empty states consistent with the existing application.

---

## 11. Performance

Assume forms can eventually have hundreds or thousands of submissions.

Do not render every submission into the DOM unnecessarily.

Use the existing application's preferred approach for:

- Pagination
- Virtualized lists
- Lazy loading
- Server-side filtering/searching if available

Do not introduce unnecessary infrastructure or libraries if the existing stack already provides a suitable solution.

---

## 12. Architecture / Code Rules

Before implementing:

1. Inspect the existing project structure.
2. Find the existing form/question/response models.
3. Find existing UI components and design-system primitives.
4. Reuse existing components wherever possible.
5. Do not create duplicate abstractions.
6. Do not change the application's architecture or technology stack.
7. Keep components feature-based and logically owned by the Responses feature.
8. Keep business logic separate from presentation where the existing architecture expects it.
9. Do not use `any`.
10. Keep the implementation simple and maintainable.

Do not invent APIs or database fields if equivalent existing functionality already exists.

If backend functionality is missing, clearly identify what is required instead of silently creating an incompatible structure.

---

## 13. Implementation Order

Implement in this order:

1. Responses page shell
2. Tabs/navigation
3. Overview
4. Question result cards
5. Questions analysis view
6. Submission list
7. Submission detail
8. Search/filter/sort
9. Loading/empty/error states
10. Responsive behavior
11. Performance optimization
12. Final visual consistency pass

---

## 14. Final Quality Check

Before considering the feature complete, verify:

- Does the user immediately understand the response count?
- Can they understand the overall results without opening submissions?
- Can they analyze one question across all respondents?
- Can they inspect one complete submission?
- Can they move quickly between submissions?
- Can they find a specific submission?
- Does every question type render appropriately?
- Does the UI remain usable with hundreds/thousands of responses?
- Does mobile feel intentionally designed rather than compressed?
- Does everything visually match the existing application?

Most importantly:

**Do not merely build a table of responses. Build three useful ways of understanding the same response dataset: Overview, Questions, and Submissions.**