# F20 Template editor

URL `/physio-dashboard/templates/create`, with `template_id` when editing. The designer is the custom question builder. SurveyJS renders the preview. `survey-creator-react` is not used.

`GET /api/physio/templates/editor` returns a blank draft. The same path with `template_id` reopens that template, including locked question ids when answers exist. `POST` the same path saves through `TemplateService::createCustomTemplate` or `updateCustomTemplate`. Field names stay `newTemplate_*`. Publication is `draft` or `published`. A template this therapist cannot edit returns 422. Another therapist's template returns 404.

CSS: `surveyjs-physio.css`, `templates.css`, `template-fillout.css`, plus the EditTemplate registry bundle.
