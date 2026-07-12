Plain-language summary — for the technical version of any of these, see TheraLink-Patient-Account-and-Portal-Architecture.md.

### Getting an account
- A patient can never sign themselves up — an admin or therapist must create their account first.
- When a brand-new account is created, one activation link is sent automatically by text message.
- Linking an existing patient to another therapist does not send a new activation message.
- That link can be resent if needed, but only once per hour per patient (or per guardian, for phone-less children).
- WhatsApp isn't turned on yet — activation only goes by SMS.
- The patient opens the link, sets their own password, and that becomes their login from then on.
- For a child with no phone, the text goes to the guardian instead — the guardian sets the password and logs in on the child's behalf.
- The activation link stops working 48 hours after it's sent.
- Once someone has logged in, activation links can no longer be sent for that account.

### Logging in
- A patient logs in with their phone number or email, plus their password.
- The very first time they log in, their account is marked as officially started.
- Identity details (name, birthday, gender, phone, email) are the same across every therapist they see — update it once, it updates everywhere.
- A patient can update their own identity details from the Profile page.
- Medical and treatment details stay separate and private per therapist.
- When a child logs in on their own for the first time, any guardian who was managing their account loses that access link.

### Seeing more than one therapist
- A patient can be connected to more than one therapist at the same time.
- The first therapist they were added under is automatically approved to share reports.
- Any therapist added after that needs the patient's manual approval before reports can be shared — but only after the patient has logged in at least once.
- Before the patient has logged in, extra therapists show as waiting — no approve or decline buttons yet.
- [NEEDS NAJDI INPUT: If the patient doesn't respond in time, does it auto-count as declined after 24 hours (per draft/docs) or 7 days (per live code)?]
- A patient can Approve or Decline each additional therapist separately.
- [NEEDS NAJDI INPUT: After declining, does the therapist still appear in the portal for appointments and contact (per draft/docs), or disappear from the patient's view entirely (per live code)?]
- Once declined, the patient can't switch it back to approved themselves — only the therapist can send a new request.
- After logging in, the patient lands on My Files — there is no separate Dashboard page.

### Children / guardians
- A guardian can log in and manage a child's account on their behalf.
- A guardian can Approve or Decline reports access for the child, same as the child could.
- A guardian can update a linked child's identity details from Profile.
- A guardian cannot change the child's password from the portal — only the child can, once they have their own login.
- Only a therapist (not the guardian) can hand a child's account over to the guardian's phone in the first place.

### What a patient can and can't do
- The portal is read-only for now — no booking appointments, no paying online, no messaging.
- [NEEDS NAJDI INPUT: Can a patient see their next upcoming appointment? Draft/docs say yes; no appointment view exists in the live patient portal after Dashboard removal.]
- A patient can view files and reports their therapist has shared (once access is approved), but can't upload or edit anything.
- A patient can change their own password at any time from the Profile page.

### Accounts and safety
- If an admin or therapist tries to remove a patient who has real treatment history with that therapist, the system blocks it.
- If a therapist removes a patient on their side, the patient's record isn't deleted — it's just unlinked from that therapist.
- Each therapist only ever sees their own notes and history with a patient — nothing crosses over between therapists.
