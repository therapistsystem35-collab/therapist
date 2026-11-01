# Design system warning list

Phase 0 record of every current violation under `resources/js/spa/pages` and `resources/js/spa/shells`. The test fails when this file and the code disagree. It does not fail because these lines exist. Phases 5–7 empty the list, one portal at a time.

Rules: a raw `<button>`, `<input>`, `<select>`, or `<textarea>`; a `fi-btn` or `tm-btn` class; `className` passed to a design-system component.

Scanner: `tests/Unit/Architecture/DesignSystemContractGuardTest.php`. Plan: `6-design-system-plan.md`.

Count: 1339

## `resources/js/spa/pages/_dev/ComponentsShowcase.tsx`

- L428 class tm-btn
- L428 raw <button>
- L432 class tm-btn
- L432 raw <button>
- L436 class tm-btn
- L436 raw <button>
- L439 class tm-btn
- L439 raw <button>
- L442 class tm-btn
- L442 raw <button>
- L462 raw <input>
- L467 class tm-btn
- L467 raw <button>
- L470 raw <button>
- L472 class tm-btn
- L495 class tm-btn
- L495 raw <button>
- L498 class tm-btn
- L498 raw <button>
- L529 raw <button>
- L531 class tm-btn
- L540 class tm-btn
- L540 raw <button>
- L543 class tm-btn
- L543 raw <button>
- L554 class tm-btn
- L554 raw <button>
- L578 raw <button>
- L591 raw <textarea>
- L607 <Card> passes className
- L691 <PhoneCountryInput> passes className
- L714 raw <button>
## `resources/js/spa/pages/admin/Admins.tsx`

- L237 raw <button>
- L286 raw <button>
- L289 raw <button>
- L344 <PhoneCountryInput> passes className
- L352 class tm-btn
- L352 raw <button>
- L355 class tm-btn
- L355 raw <button>
- L407 class tm-btn
- L407 raw <button>
- L410 class tm-btn
- L410 raw <button>
## `resources/js/spa/pages/admin/AiUsage.tsx`

- L212 raw <button>
- L219 raw <input>
- L221 raw <input>
- L222 raw <button>
- L224 raw <button>
- L351 raw <button>
## `resources/js/spa/pages/admin/Analytics.tsx`

- L212 raw <button>
- L217 raw <select>
- L225 raw <input>
- L229 raw <input>
- L235 raw <select>
- L243 raw <input>
- L256 raw <button>
- L262 raw <button>
- L270 raw <input>
- L274 raw <button>
- L279 raw <button>
- L281 raw <button>
- L359 raw <button>
- L362 raw <select>
- L542 raw <button>
- L763 raw <button>
- L764 raw <button>
## `resources/js/spa/pages/admin/Billing.tsx`

- L84 raw <input>
- L88 raw <select>
- L94 raw <select>
- L101 raw <select>
- L107 raw <button>
- L136 raw <button>
- L148 raw <button>
- L210 raw <input>
- L216 class tm-btn
- L216 raw <button>
- L217 class tm-btn
- L217 raw <button>
## `resources/js/spa/pages/admin/BlogCategories.tsx`

- L95 raw <input>
- L123 raw <input>
- L129 raw <button>
- L130 raw <button>
- L136 raw <button>
- L146 class tm-btn
- L146 raw <button>
- L147 class tm-btn
- L147 raw <button>
- L245 raw <input>
- L250 raw <input>
- L256 raw <input>
- L268 raw <textarea>
- L273 raw <textarea>
- L277 raw <input>
- L283 raw <button>
## `resources/js/spa/pages/admin/BlogPostForm.tsx`

- L259 raw <button>
- L289 raw <button>
- L290 raw <button>
- L294 raw <button>
- L296 raw <button>
- L312 raw <input>
- L322 raw <button>
- L323 raw <button>
- L328 raw <input>
- L332 raw <input>
- L340 raw <textarea>
- L348 raw <button>
- L358 raw <input>
- L364 raw <select>
- L371 raw <textarea>
- L374 raw <textarea>
- L379 raw <input>
- L380 raw <textarea>
- L381 raw <button>
- L384 raw <button>
- L390 raw <input>
- L391 raw <input>
- L392 raw <button>
- L397 raw <button>
- L400 raw <button>
- L403 raw <input>
- L405 raw <textarea>
- L413 raw <input>
- L419 raw <input>
- L421 raw <input>
- L426 raw <button>
- L435 class tm-btn
- L435 raw <button>
- L436 class tm-btn
- L436 raw <button>
- L453 raw <textarea>
- L457 class tm-btn
- L457 raw <button>
- L458 class tm-btn
- L458 raw <button>
## `resources/js/spa/pages/admin/BlogPosts.tsx`

- L75 raw <input>
- L76 raw <select>
- L82 raw <select>
- L88 raw <select>
- L132 raw <button>
- L134 raw <button>
## `resources/js/spa/pages/admin/BroadcastModal.tsx`

- L190 raw <input>
- L208 raw <select>
- L244 raw <button>
- L261 raw <input>
- L276 raw <button>
- L311 raw <input>
- L325 raw <textarea>
- L352 class tm-btn
- L352 raw <button>
- L355 class tm-btn
- L355 raw <button>
- L373 class tm-btn
- L373 raw <button>
- L376 class tm-btn
- L376 raw <button>
## `resources/js/spa/pages/admin/CaseBriefLimits.tsx`

- L124 raw <button>
- L137 raw <input>
- L141 raw <select>
- L149 raw <button>
- L151 raw <button>
- L167 raw <button>
- L196 raw <button>
- L199 raw <button>
- L227 raw <select>
- L235 raw <input>
- L242 class tm-btn
- L242 raw <button>
- L243 class tm-btn
- L243 raw <button>
- L259 raw <input>
- L267 class tm-btn
- L267 raw <button>
- L268 class tm-btn
- L268 raw <button>
- L283 class tm-btn
- L283 raw <button>
- L284 class tm-btn
- L284 raw <button>
## `resources/js/spa/pages/admin/CompanyExpenses.tsx`

- L185 raw <button>
- L189 raw <button>
- L203 raw <select>
- L210 raw <select>
- L222 raw <input>
- L226 raw <input>
- L234 raw <button>
- L236 raw <button>
- L282 raw <button>
- L299 raw <button>
- L335 class tm-btn
- L335 raw <button>
- L336 class tm-btn
- L336 raw <button>
- L349 class tm-btn
- L349 raw <button>
- L350 class tm-btn
- L350 raw <button>
- L359 class tm-btn
- L359 raw <button>
- L360 class tm-btn
- L360 raw <button>
- L375 raw <input>
- L376 class tm-btn
- L376 raw <button>
- L394 raw <button>
- L397 raw <button>
- L402 class tm-btn
- L402 raw <button>
- L413 raw <input>
- L415 raw <input>
- L418 class tm-btn
- L418 raw <button>
- L425 class tm-btn
- L425 raw <button>
- L446 raw <select>
- L454 raw <input>
- L459 raw <input>
- L464 raw <input>
- L469 raw <textarea>
## `resources/js/spa/pages/admin/ContactSubmissions.tsx`

- L249 raw <button>
- L262 raw <input>
- L266 raw <select>
- L273 raw <select>
- L285 raw <input>
- L287 raw <input>
- L288 raw <button>
- L289 raw <button>
- L296 raw <button>
- L335 raw <button>
- L400 raw <button>
- L402 class tm-btn
- L417 class tm-btn
- L417 raw <button>
- L457 raw <button>
- L464 raw <button>
- L479 raw <button>
- L487 raw <button>
- L493 raw <button>
## `resources/js/spa/pages/admin/Dashboard.tsx`

- L198 raw <button>
- L411 raw <button>
## `resources/js/spa/pages/admin/ExerciseDetails.tsx`

- L106 raw <button>
- L107 raw <button>
- L153 raw <button>
- L162 raw <button>
- L177 raw <input>
- L178 raw <select>
- L199 raw <button>
- L200 raw <button>
- L212 class tm-btn
- L212 raw <button>
- L213 class tm-btn
- L213 raw <button>
- L236 class tm-btn
- L236 raw <button>
- L237 class tm-btn
- L237 raw <button>
- L259 raw <input>
- L262 class tm-btn
- L262 raw <button>
- L263 class tm-btn
- L263 raw <button>
## `resources/js/spa/pages/admin/ExerciseForm.tsx`

- L58 raw <select>
- L71 raw <input>
- L76 raw <textarea>
- L81 raw <textarea>
- L85 raw <input>
- L102 raw <input>
- L109 raw <input>
- L110 raw <input>
- L112 raw <input>
- L119 raw <select>
- L131 raw <input>
## `resources/js/spa/pages/admin/ExerciseLibraryImport.tsx`

- L87 raw <button>
- L88 raw <button>
- L89 raw <button>
- L100 raw <select>
- L103 raw <select>
- L106 raw <select>
- L110 raw <button>
- L111 raw <button>
- L112 raw <button>
- L122 raw <input>
- L123 raw <input>
- L126 class tm-btn
- L126 raw <button>
- L127 class tm-btn
- L127 raw <button>
- L133 class tm-btn
- L133 raw <button>
- L137 class tm-btn
- L137 raw <button>
- L143 raw <input>
- L145 raw <select>
- L150 class tm-btn
- L150 raw <button>
- L151 class tm-btn
- L151 raw <button>
## `resources/js/spa/pages/admin/Exercises.tsx`

- L90 raw <button>
- L107 raw <input>
- L113 raw <select>
- L118 raw <select>
- L123 raw <button>
- L157 raw <button>
- L166 raw <button>
- L213 class tm-btn
- L213 raw <button>
- L214 class tm-btn
- L214 raw <button>
- L229 raw <select>
## `resources/js/spa/pages/admin/Leads.tsx`

- L201 raw <button>
- L214 raw <input>
- L226 raw <select>
- L233 raw <select>
- L241 raw <input>
- L248 raw <button>
- L251 raw <button>
- L270 raw <button>
- L311 raw <button>
- L314 raw <button>
- L352 raw <input>
- L357 <PhoneCountryInput> passes className
- L361 raw <select>
- L368 raw <select>
- L376 raw <input>
- L381 raw <textarea>
- L388 class tm-btn
- L388 raw <button>
- L389 class tm-btn
- L389 raw <button>
- L404 raw <input>
- L409 raw <input>
- L414 raw <select>
- L421 raw <select>
- L429 raw <input>
- L434 raw <textarea>
- L441 class tm-btn
- L441 raw <button>
- L442 class tm-btn
- L442 raw <button>
- L458 class tm-btn
- L458 raw <button>
- L459 class tm-btn
- L459 raw <button>
## `resources/js/spa/pages/admin/PatientDetail.tsx`

- L96 raw <button>
- L102 raw <button>
- L118 raw <button>
- L153 raw <button>
- L154 raw <button>
- L164 class tm-btn
- L164 raw <button>
- L165 class tm-btn
- L165 raw <button>
- L192 raw <input>
- L193 raw <input>
- L194 raw <input>
- L195 raw <input>
- L197 raw <select>
- L199 raw <input>
- L200 <PhoneCountryInput> passes className
- L201 raw <input>
- L203 raw <select>
- L208 raw <input>
- L209 raw <input>
- L210 raw <input>
- L212 class tm-btn
- L212 raw <button>
- L213 class tm-btn
- L213 raw <button>
- L230 raw <input>
- L232 raw <input>
- L234 <PhoneCountryInput> passes className
- L236 raw <input>
- L238 class tm-btn
- L238 raw <button>
- L239 class tm-btn
- L239 raw <button>
## `resources/js/spa/pages/admin/Patients.tsx`

- L106 raw <input>
- L107 raw <input>
- L108 raw <input>
- L109 raw <input>
- L110 raw <input>
- L111 raw <button>
- L114 raw <button>
- L133 raw <input>
- L136 raw <input>
- L139 raw <select>
- L144 raw <select>
- L151 raw <button>
- L152 raw <button>
- L211 raw <button>
- L212 raw <button>
- L233 class tm-btn
- L233 raw <button>
- L234 class tm-btn
- L234 raw <button>
- L240 raw <input>
- L245 class tm-btn
- L245 raw <button>
- L246 class tm-btn
- L246 raw <button>
- L254 raw <input>
- L256 raw <input>
- L300 raw <input>
- L302 raw <input>
- L304 raw <input>
- L306 raw <input>
- L308 raw <input>
- L310 raw <select>
- L312 raw <input>
- L316 raw <button>
- L323 raw <input>
- L325 raw <input>
- L330 class tm-btn
- L330 raw <button>
- L331 class tm-btn
- L331 raw <button>
## `resources/js/spa/pages/admin/PlanDetails.tsx`

- L134 raw <button>
- L135 raw <button>
- L168 raw <button>
- L191 raw <button>
- L196 raw <select>
- L202 raw <select>
- L219 raw <button>
- L225 raw <button>
- L242 class tm-btn
- L242 raw <button>
- L243 class tm-btn
- L243 raw <button>
- L251 class tm-btn
- L251 raw <button>
- L252 class tm-btn
- L252 raw <button>
- L282 raw <input>
- L285 raw <input>
- L287 raw <input>
- L289 raw <input>
- L291 raw <textarea>
- L292 raw <input>
- L293 raw <input>
- L294 raw <input>
- L296 class tm-btn
- L296 raw <button>
- L316 raw <select>
- L320 raw <input>
- L323 raw <input>
- L325 raw <input>
- L326 raw <input>
- L328 class tm-btn
- L328 raw <button>
- L342 class tm-btn
- L342 raw <button>
## `resources/js/spa/pages/admin/Seeds.tsx`

- L63 raw <button>
- L78 class tm-btn
- L78 raw <button>
- L79 class tm-btn
- L79 raw <button>
## `resources/js/spa/pages/admin/Storage.tsx`

- L84 raw <input>
- L88 raw <button>
- L206 raw <button>
- L212 raw <button>
- L213 raw <button>
- L214 raw <button>
- L219 raw <input>
- L223 class tm-btn
- L223 raw <button>
- L224 class tm-btn
- L224 raw <button>
- L267 raw <button>
## `resources/js/spa/pages/admin/SubscriptionPlans.tsx`

- L71 raw <button>
- L80 raw <select>
- L83 raw <select>
- L123 raw <button>
- L148 raw <button>
- L187 raw <input>
- L190 raw <input>
- L193 raw <input>
- L195 raw <input>
- L197 raw <textarea>
- L198 raw <input>
- L199 raw <input>
- L200 raw <input>
- L203 raw <input>
- L205 class tm-btn
- L205 raw <button>
- L206 class tm-btn
- L206 raw <button>
- L227 raw <input>
- L228 raw <input>
- L230 class tm-btn
- L230 raw <button>
- L231 class tm-btn
- L231 raw <button>
## `resources/js/spa/pages/admin/SubscriptionPlansViewMode.tsx`

- L37 raw <button>
## `resources/js/spa/pages/admin/SystemActivity.tsx`

- L261 raw <input>
- L269 raw <button>
- L286 raw <button>
- L290 raw <button>
- L296 raw <input>
- L298 raw <input>
- L299 raw <button>
- L300 raw <button>
- L307 raw <button>
- L320 raw <select>
- L330 raw <button>
- L376 raw <button>
- L397 raw <button>
- L398 raw <button>
- L472 class tm-btn
- L472 raw <button>
- L535 raw <input>
- L536 raw <button>
- L540 raw <button>
- L592 raw <button>
- L599 raw <input>
- L613 raw <button>
## `resources/js/spa/pages/admin/SystemErrors.tsx`

- L108 raw <input>
- L116 raw <button>
- L158 raw <button>
- L161 raw <button>
- L204 class tm-btn
- L204 raw <button>
- L206 class tm-btn
- L206 raw <button>
- L213 class tm-btn
- L213 raw <button>
- L214 class tm-btn
- L214 raw <button>
- L224 class tm-btn
- L224 raw <button>
- L225 class tm-btn
- L225 raw <button>
- L251 raw <button>
- L258 raw <button>
- L270 raw <button>
- L278 raw <button>
- L284 raw <button>
## `resources/js/spa/pages/admin/SystemSettings.tsx`

- L213 raw <button>
- L226 raw <input>
- L231 <PhoneCountryInput> passes className
- L236 raw <button>
- L246 raw <button>
- L260 raw <button>
- L280 raw <input>
- L287 raw <button>
- L300 raw <input>
- L305 raw <input>
- L310 raw <button>
- L337 class tm-btn
- L337 raw <button>
- L338 class tm-btn
- L338 raw <button>
- L356 class tm-btn
- L356 raw <button>
- L357 class tm-btn
- L357 raw <button>
- L376 raw <input>
- L389 raw <input>
- L390 raw <button>
## `resources/js/spa/pages/admin/Templates.tsx`

- L52 raw <button>
- L75 raw <button>
- L116 raw <input>
- L117 raw <input>
- L122 raw <select>
- L134 raw <input>
- L137 raw <textarea>
- L140 raw <select>
- L145 raw <input>
- L146 raw <input>
- L150 class tm-btn
- L150 raw <button>
- L151 class tm-btn
- L151 raw <button>
## `resources/js/spa/pages/admin/TherapistCreateModal.tsx`

- L134 raw <input>
- L137 raw <input>
- L140 raw <input>
- L144 <PhoneCountryInput> passes className
- L147 raw <input>
- L150 raw <select>
- L155 raw <input>
- L158 raw <input>
- L161 raw <input>
- L164 raw <input>
- L167 raw <input>
- L170 raw <select>
- L178 raw <select>
- L196 raw <input>
- L199 raw <input>
- L205 raw <input>
- L211 class tm-btn
- L211 raw <button>
- L212 class tm-btn
- L212 raw <button>
## `resources/js/spa/pages/admin/TherapistDetails.tsx`

- L168 raw <button>
- L173 raw <button>
- L177 raw <button>
- L183 raw <button>
- L227 raw <button>
- L257 class tm-btn
- L257 raw <button>
- L258 class tm-btn
- L258 raw <button>
- L338 raw <button>
- L339 raw <button>
- L340 raw <button>
- L347 raw <input>
- L348 raw <select>
- L423 raw <button>
- L437 raw <button>
- L458 class tm-btn
- L458 raw <button>
- L459 class tm-btn
- L459 raw <button>
- L500 raw <button>
- L506 raw <input>
- L507 raw <input>
- L508 raw <button>
- L547 raw <input>
- L550 raw <input>
- L552 raw <input>
- L555 <PhoneCountryInput> passes className
- L557 raw <input>
- L559 raw <input>
- L561 raw <input>
- L564 raw <input>
- L566 class tm-btn
- L566 raw <button>
- L567 class tm-btn
- L567 raw <button>
- L599 raw <select>
- L604 raw <select>
- L610 raw <input>
- L612 class tm-btn
- L612 raw <button>
- L613 class tm-btn
- L613 raw <button>
- L632 raw <input>
- L634 raw <textarea>
- L636 class tm-btn
- L636 raw <button>
- L637 class tm-btn
- L637 raw <button>
- L655 raw <textarea>
- L657 class tm-btn
- L657 raw <button>
- L658 class tm-btn
- L658 raw <button>
- L677 raw <input>
- L679 raw <textarea>
- L681 class tm-btn
- L681 raw <button>
- L682 class tm-btn
- L682 raw <button>
## `resources/js/spa/pages/admin/Therapists.tsx`

- L123 raw <input>
- L139 raw <select>
- L146 raw <select>
- L154 raw <select>
- L164 raw <button>
- L167 raw <button>
- L174 raw <button>
- L223 raw <button>
- L239 raw <button>
- L260 raw <button>
- L309 class tm-btn
- L309 raw <button>
- L310 class tm-btn
- L310 raw <button>
## `resources/js/spa/pages/admin/WhishPay.tsx`

- L118 raw <button>
- L121 raw <button>
- L132 raw <button>
## `resources/js/spa/pages/auth/AuthPages.tsx`

- L43 raw <input>
- L85 raw <input>
- L89 raw <button>
- L124 raw <input>
- L129 raw <input>
- L134 raw <input>
- L162 raw <input>
- L165 raw <button>
- L195 raw <input>
- L225 raw <button>
- L274 raw <input>
- L278 raw <input>
## `resources/js/spa/pages/auth/AuthScreen.tsx`

- L66 raw <button>
## `resources/js/spa/pages/auth/LoginPage.tsx`

- L323 raw <input>
- L352 raw <input>
- L367 raw <button>
- L402 raw <button>
## `resources/js/spa/pages/booking/BookingFlow.tsx`

- L223 raw <button>
- L240 raw <button>
- L259 raw <button>
- L266 raw <button>
- L289 raw <input>
- L290 raw <input>
- L291 raw <input>
- L294 raw <button>
- L306 raw <input>
- L307 raw <button>
- L320 raw <button>
## `resources/js/spa/pages/booking/BookingManage.tsx`

- L236 raw <button>
- L348 raw <button>
- L352 raw <button>
- L358 raw <input>
## `resources/js/spa/pages/patient/BookAppointmentPage.tsx`

- L220 raw <select>
- L237 raw <select>
- L258 raw <select>
- L286 raw <select>
- L310 raw <button>
- L330 raw <input>
- L333 raw <button>
- L362 raw <button>
- L367 raw <button>
## `resources/js/spa/pages/patient/CaseDetailPage.tsx`

- L403 raw <button>
- L435 raw <button>
- L600 raw <button>
- L620 raw <button>
- L622 class tm-btn
- L664 raw <button>
- L674 raw <button>
## `resources/js/spa/pages/patient/HomePage.tsx`

- L113 raw <button>
- L274 class tm-btn
- L278 class tm-btn
- L288 class tm-btn
- L288 raw <button>
- L289 class tm-btn
- L289 raw <button>
- L292 class tm-btn
- L292 raw <button>
- L293 class tm-btn
- L293 raw <button>
- L294 class tm-btn
- L294 raw <button>
## `resources/js/spa/pages/patient/ProfilePage.tsx`

- L158 raw <input>
- L167 raw <button>
- L371 raw <button>
- L397 raw <button>
- L428 raw <input>
- L434 raw <select>
- L453 <PhoneCountryInput> passes className
- L462 raw <input>
- L480 raw <select>
- L494 raw <textarea>
- L500 class tm-btn
- L500 raw <button>
- L512 raw <button>
- L540 class tm-btn
- L540 raw <button>
- L558 raw <button>
- L588 raw <button>
- L590 class tm-btn
- L617 class tm-btn
- L617 raw <button>
- L620 class tm-btn
- L620 raw <button>
- L654 raw <input>
## `resources/js/spa/pages/patient/TherapistDetailPage.tsx`

- L175 class tm-btn
## `resources/js/spa/pages/physio/AnalysisPage.tsx`

- L203 raw <button>
- L206 raw <button>
- L222 raw <button>
- L230 raw <input>
- L232 raw <input>
- L233 raw <button>
- L237 raw <button>
## `resources/js/spa/pages/physio/AppointmentsPage.tsx`

- L301 raw <button>
- L308 raw <input>
- L322 raw <button>
- L327 raw <button>
- L345 raw <button>
- L349 raw <button>
- L355 raw <button>
- L361 raw <button>
- L362 raw <button>
- L363 raw <button>
- L369 raw <button>
- L381 raw <select>
- L389 raw <select>
- L397 raw <select>
- L458 raw <input>
- L463 raw <input>
- L468 raw <input>
- L470 raw <input>
- L472 raw <button>
- L478 raw <select>
- L485 raw <button>
- L489 raw <button>
- L490 raw <button>
- L495 raw <textarea>
- L500 class tm-btn
- L500 raw <button>
- L501 class tm-btn
- L501 raw <button>
- L528 class tm-btn
- L528 raw <button>
- L540 raw <button>
- L552 class tm-btn
- L552 raw <button>
- L553 class tm-btn
- L553 raw <button>
- L565 raw <button>
- L568 class tm-btn
- L568 raw <button>
- L578 class tm-btn
- L578 raw <button>
- L579 class tm-btn
- L579 raw <button>
- L585 raw <select>
- L588 raw <textarea>
- L593 class tm-btn
- L593 raw <button>
- L594 class tm-btn
- L594 raw <button>
- L600 class tm-btn
- L600 raw <button>
- L601 class tm-btn
- L601 raw <button>
## `resources/js/spa/pages/physio/ExerciseDetails.tsx`

- L143 raw <button>
- L144 raw <button>
- L181 raw <button>
- L185 raw <button>
- L186 raw <button>
- L198 raw <button>
- L200 raw <button>
- L216 raw <input>
- L217 raw <select>
- L218 raw <select>
- L219 raw <select>
- L221 raw <input>
- L222 raw <button>
- L253 raw <button>
- L254 raw <button>
- L255 raw <button>
- L265 class tm-btn
- L265 raw <button>
- L270 raw <input>
- L271 class tm-btn
- L271 raw <button>
- L274 class tm-btn
- L274 raw <button>
- L289 raw <button>
- L292 raw <button>
## `resources/js/spa/pages/physio/ExerciseForm.tsx`

- L67 raw <input>
- L72 raw <textarea>
- L78 raw <input>
- L85 raw <textarea>
- L90 raw <input>
- L96 raw <input>
- L102 raw <input>
- L111 class tm-btn
- L111 raw <button>
- L112 class tm-btn
- L112 raw <button>
- L123 raw <select>
## `resources/js/spa/pages/physio/Exercises.tsx`

- L167 raw <button>
- L169 raw <button>
- L174 raw <button>
- L177 raw <button>
- L178 raw <button>
- L197 raw <button>
- L199 raw <button>
- L209 raw <button>
- L214 raw <button>
- L215 raw <button>
- L217 raw <button>
- L225 raw <input>
- L226 raw <select>
- L227 raw <select>
- L228 raw <select>
- L229 raw <select>
- L230 raw <select>
- L231 raw <button>
- L233 raw <button>
- L242 raw <input>
- L248 raw <button>
- L263 raw <input>
- L265 raw <button>
- L275 raw <button>
- L276 raw <button>
- L281 raw <button>
- L282 raw <button>
## `resources/js/spa/pages/physio/IncomeStatementPage.tsx`

- L143 raw <button>
- L152 raw <button>
- L166 raw <button>
- L179 raw <select>
- L190 raw <input>
- L192 raw <input>
- L196 raw <button>
- L197 raw <button>
- L200 raw <button>
- L204 raw <button>
- L310 raw <button>
- L311 raw <button>
## `resources/js/spa/pages/physio/Patients.tsx`

- L259 raw <button>
- L286 raw <button>
- L299 raw <input>
- L318 raw <button>
- L328 raw <button>
- L329 raw <button>
- L392 raw <button>
- L435 <PhoneCountryInput> passes className
- L439 raw <input>
- L444 raw <input>
- L449 raw <input>
- L453 raw <input>
- L458 raw <input>
- L462 raw <select>
- L471 raw <input>
- L472 raw <input>
- L477 raw <input>
- L483 raw <input>
- L487 raw <input>
- L491 <PhoneCountryInput> passes className
- L495 raw <select>
- L515 class tm-btn
- L515 raw <button>
- L519 class tm-btn
- L519 raw <button>
- L526 class tm-btn
- L526 raw <button>
- L530 class tm-btn
- L530 raw <button>
- L533 class tm-btn
- L533 raw <button>
- L556 raw <select>
## `resources/js/spa/pages/physio/Settings.tsx`

- L201 raw <button>
- L323 class tm-btn
- L325 raw <input>
- L328 class tm-btn
- L328 raw <button>
- L341 raw <input>
- L344 raw <input>
- L347 raw <input>
- L350 raw <select>
- L362 raw <input>
- L365 <PhoneCountryInput> passes className
- L370 raw <button>
- L417 raw <input>
- L420 raw <button>
- L438 raw <select>
- L442 raw <button>
- L528 raw <button>
- L534 raw <button>
- L551 raw <button>
- L552 raw <button>
- L553 raw <button>
- L563 raw <input>
- L566 raw <input>
- L569 <PhoneCountryInput> passes className
- L572 raw <input>
- L579 raw <input>
- L581 raw <button>
- L587 class tm-btn
- L587 raw <button>
- L588 class tm-btn
- L588 raw <button>
- L632 raw <button>
- L672 raw <button>
- L681 class tm-btn
- L681 raw <button>
- L682 class tm-btn
- L682 raw <button>
- L710 raw <button>
- L711 raw <button>
- L716 raw <input>
- L724 raw <input>
- L727 raw <button>
- L760 raw <input>
- L835 raw <select>
- L839 raw <button>
- L855 raw <button>
- L861 raw <input>
- L863 raw <button>
- L868 class tm-btn
- L868 raw <button>
- L869 class tm-btn
- L869 raw <button>
- L889 raw <button>
- L890 raw <button>
- L950 raw <input>
- L957 raw <button>
- L959 raw <button>
- L976 raw <input>
- L979 raw <input>
- L985 raw <input>
- L989 raw <input>
- L996 raw <input>
- L997 raw <input>
- L1000 raw <button>
- L1006 raw <button>
- L1011 raw <button>
- L1017 raw <button>
- L1021 class tm-btn
- L1021 raw <button>
- L1022 class tm-btn
- L1022 raw <button>
- L1032 raw <input>
- L1033 raw <input>
- L1034 raw <input>
- L1035 raw <button>
- L1071 raw <input>
- L1072 raw <button>
## `resources/js/spa/pages/physio/Subscription.tsx`

- L197 raw <button>
- L204 raw <button>
- L206 raw <button>
- L226 raw <button>
- L232 raw <button>
- L312 raw <select>
- L315 raw <select>
- L318 raw <select>
- L320 raw <button>
- L343 raw <button>
- L368 raw <button>
- L375 raw <button>
- L411 raw <button>
- L460 class tm-btn
- L460 raw <button>
- L461 class tm-btn
- L461 raw <button>
- L481 class tm-btn
- L481 raw <button>
- L482 class tm-btn
- L482 raw <button>
- L486 class tm-btn
- L486 raw <button>
- L502 class tm-btn
- L502 raw <button>
## `resources/js/spa/pages/physio/TemplateEditorPage.tsx`

- L133 raw <input>
- L135 raw <textarea>
- L136 raw <input>
- L137 raw <input>
- L138 raw <input>
- L146 raw <input>
- L147 raw <select>
- L150 raw <input>
- L152 raw <input>
- L156 raw <input>
- L157 raw <input>
- L158 raw <input>
- L162 raw <button>
- L169 raw <button>
- L174 raw <button>
- L179 raw <button>
## `resources/js/spa/pages/physio/Templates.tsx`

- L120 raw <input>
- L153 raw <button>
- L200 raw <button>
- L212 raw <button>
- L248 class tm-btn
- L248 raw <button>
- L251 raw <button>
- L253 class tm-btn
## `resources/js/spa/pages/physio/patients/AppointmentsChainPage.tsx`

- L239 raw <button>
- L251 raw <button>
- L258 raw <button>
- L262 raw <button>
- L271 raw <button>
- L299 raw <button>
- L327 raw <button>
- L342 raw <button>
- L404 raw <button>
- L445 raw <input>
- L450 raw <input>
- L452 raw <input>
- L455 raw <button>
- L462 raw <select>
- L469 raw <button>
- L470 raw <button>
- L473 raw <select>
- L487 raw <button>
- L497 raw <textarea>
- L503 class tm-btn
- L503 raw <button>
- L504 class tm-btn
- L504 raw <button>
- L563 class tm-btn
- L563 raw <button>
- L578 class tm-btn
- L578 raw <button>
- L579 class tm-btn
- L579 raw <button>
## `resources/js/spa/pages/physio/patients/CaseDetailPage.tsx`

- L200 raw <button>
- L202 raw <button>
- L212 raw <button>
- L243 raw <button>
- L248 raw <button>
- L249 raw <button>
- L250 raw <button>
- L261 raw <button>
- L274 raw <button>
- L281 raw <button>
- L288 raw <button>
- L293 raw <button>
- L295 raw <button>
- L306 raw <button>
- L312 raw <input>
- L315 raw <input>
- L316 class tm-btn
- L316 raw <button>
- L322 raw <input>
- L323 raw <input>
- L324 raw <input>
- L325 raw <select>
- L329 raw <select>
- L335 raw <select>
- L339 class tm-btn
- L339 raw <button>
- L346 raw <input>
- L347 raw <input>
- L348 raw <textarea>
- L349 class tm-btn
- L349 raw <button>
- L354 raw <textarea>
- L355 raw <textarea>
- L356 raw <textarea>
- L357 raw <textarea>
- L358 class tm-btn
- L358 raw <button>
- L368 raw <button>
- L384 raw <button>
- L385 raw <button>
- L386 class tm-btn
- L386 raw <button>
- L396 raw <textarea>
- L398 class tm-btn
- L398 raw <button>
- L405 raw <select>
- L411 class tm-btn
- L411 raw <button>
- L417 raw <input>
- L419 raw <input>
- L420 class tm-btn
- L420 raw <button>
- L426 raw <select>
- L430 class tm-btn
- L430 raw <button>
- L436 raw <input>
- L438 class tm-btn
- L438 raw <button>
- L443 class tm-btn
- L443 raw <button>
- L445 raw <input>
- L447 class tm-btn
- L447 raw <button>
- L449 raw <input>
- L466 class tm-btn
- L466 raw <button>
- L488 raw <button>
- L514 raw <textarea>
- L516 class tm-btn
- L516 raw <button>
## `resources/js/spa/pages/physio/patients/CaseDocumentsPage.tsx`

- L142 raw <button>
- L161 raw <input>
- L172 raw <select>
- L179 raw <button>
- L180 raw <button>
- L213 raw <button>
- L216 raw <button>
- L237 raw <button>
- L241 raw <button>
- L259 raw <button>
- L262 raw <button>
- L280 raw <button>
- L284 raw <button>
## `resources/js/spa/pages/physio/patients/MedicalHistoryPage.tsx`

- L87 raw <button>
- L191 raw <button>
- L215 raw <button>
- L216 raw <button>
- L228 raw <button>
- L229 raw <button>
- L260 raw <input>
- L265 raw <input>
- L269 raw <textarea>
- L274 raw <button>
- L275 raw <button>
- L312 raw <input>
- L313 raw <input>
- L314 raw <input>
- L315 raw <input>
- L316 raw <textarea>
- L368 raw <input>
- L369 raw <input>
- L370 raw <input>
- L371 raw <input>
- L372 raw <textarea>
- L424 raw <input>
- L425 raw <input>
- L426 raw <input>
- L427 raw <input>
- L428 raw <input>
- L493 raw <button>
- L497 raw <input>
- L499 raw <select>
- L505 raw <button>
- L506 raw <button>
- L517 raw <input>
- L519 raw <select>
- L530 raw <button>
- L531 raw <button>
- L532 raw <button>
- L553 raw <button>
- L564 raw <button>
- L565 raw <button>
- L573 raw <button>
- L574 raw <button>
## `resources/js/spa/pages/physio/patients/PatientProfilePage.tsx`

- L269 raw <button>
- L289 raw <button>
- L293 raw <button>
- L301 raw <button>
- L304 raw <button>
- L308 raw <button>
- L316 raw <button>
- L321 raw <button>
- L328 raw <button>
- L341 raw <button>
- L377 raw <input>
- L380 raw <button>
- L383 raw <button>
- L432 raw <button>
- L464 raw <button>
- L483 class tm-btn
- L483 raw <button>
- L484 class tm-btn
- L484 raw <button>
- L494 class tm-btn
- L494 raw <button>
- L495 class tm-btn
- L495 raw <button>
- L501 raw <input>
- L510 class tm-btn
- L510 raw <button>
- L511 class tm-btn
- L511 raw <button>
- L544 raw <input>
- L547 raw <select>
- L553 raw <select>
- L560 raw <input>
- L563 raw <input>
- L565 raw <input>
- L567 raw <textarea>
- L569 raw <textarea>
- L573 raw <select>
- L581 raw <input>
- L586 class tm-btn
- L586 raw <button>
- L626 raw <select>
- L631 raw <input>
- L637 class tm-btn
- L637 raw <button>
- L642 raw <button>
- L682 raw <button>
- L683 raw <button>
- L685 class tm-btn
- L685 raw <button>
- L719 raw <input>
- L723 raw <input>
- L727 raw <input>
- L731 raw <select>
- L738 raw <select>
- L744 raw <select>
- L750 raw <select>
- L758 raw <select>
- L765 raw <textarea>
- L769 class tm-btn
- L769 raw <button>
## `resources/js/spa/pages/physio/patients/SubjectiveInfoPage.tsx`

- L250 raw <button>
- L251 raw <button>
- L281 raw <select>
- L294 raw <select>
- L306 raw <input>
- L316 <PhoneCountryInput> passes className
- L327 raw <textarea>
- L344 <PhoneCountryInput> passes className
- L358 <PhoneCountryInput> passes className
- L386 raw <input>
- L392 <PhoneCountryInput> passes className
- L403 raw <textarea>
- L416 raw <button>
- L418 raw <button>
- L431 class tm-btn
- L431 raw <button>
- L432 class tm-btn
- L432 raw <button>
- L458 raw <textarea>
- L460 raw <input>
- L486 raw <input>
- L521 raw <input>
- L551 raw <select>
## `resources/js/spa/pages/public/ErrorPage.tsx`

- L120 raw <input>
- L121 raw <button>
- L140 raw <input>
- L141 raw <button>
## `resources/js/spa/pages/shared/NotificationsPage.tsx`

- L268 raw <button>
- L271 class tm-btn
- L290 raw <input>
- L300 raw <button>
- L308 raw <button>
- L328 raw <button>
- L340 raw <button>
- L357 raw <input>
- L361 raw <input>
- L364 raw <button>
- L377 raw <button>
- L379 class tm-btn
- L391 class tm-btn
- L391 raw <button>
- L395 class tm-btn
- L395 raw <button>
- L399 class tm-btn
- L399 raw <button>
- L428 raw <input>
- L478 class tm-btn
- L478 raw <button>
- L479 class tm-btn
- L479 raw <button>
- L499 class tm-btn
- L499 raw <button>
- L500 class tm-btn
- L500 raw <button>
- L538 class tm-btn
- L538 raw <button>
- L540 class tm-btn
- L567 raw <input>
## `resources/js/spa/shells/PhysioShell.tsx`

- L86 raw <button>
## `resources/js/spa/shells/patient/ThemeSelector.tsx`

- L73 raw <button>
## `resources/js/spa/shells/physio/GlobalPopups.tsx`

- L93 class tm-btn
- L93 raw <button>
- L112 class tm-btn
- L112 raw <button>
- L115 class tm-btn
- L115 raw <button>
- L234 raw <button>
- L370 raw <button>
## `resources/js/spa/shells/physio/PhysioMobileNav.tsx`

- L80 raw <button>
- L111 raw <button>
- L131 raw <button>
## `resources/js/spa/shells/physio/ThemeSelector.tsx`

- L43 raw <button>
- L53 raw <button>
## `resources/js/spa/shells/shared/AccountMenu.tsx`

- L31 raw <button>
- L38 raw <button>
## `resources/js/spa/shells/shared/LogoutForm.tsx`

- L11 raw <input>
## `resources/js/spa/shells/shared/PanelPageSearch.tsx`

- L106 raw <input>
- L137 raw <button>
## `resources/js/spa/shells/shared/SidebarAccountFooter.tsx`

- L34 raw <button>
