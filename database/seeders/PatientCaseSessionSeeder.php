<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class PatientCaseSessionSeeder extends Seeder
{
    /**
     * @var array<string, list<array{
     *     title: string,
     *     diagnose: string,
     *     injury_type: string,
     *     body_area: string,
     *     severity: string,
     *     cause: string,
     *     chief_complaint: string,
     *     injury_date: string,
     *     end_date: ?string,
     *     status: string,
     *     notes: string,
     *     discharge_summary?: ?string,
     *     sessions: list<array{
     *         session_date: string,
     *         duration_minutes: int,
     *         pain_level_before: int,
     *         pain_level_after: int,
     *         progression_evaluation: string,
     *         treatment: string,
     *         feedback: string,
     *         notes: string
     *     }>
     * }>>
     */
    private const PATIENT_CASES = [
        'patient1@example.com' => [
            [
                'title' => 'Lower Back Rehabilitation',
                'diagnose' => 'Lumbar disc herniation L4-L5 with radiculopathy',
                'injury_type' => 'Chronic',
                'body_area' => 'Lower Back',
                'severity' => 'moderate',
                'cause' => 'Prolonged desk work with poor ergonomics',
                'chief_complaint' => 'Persistent dull ache in lower back radiating to left glute',
                'injury_date' => '2026-05-12',
                'end_date' => null,
                'status' => 'active',
                'notes' => 'Focus on core stabilization, lumbar flexion control, and posture re-education.',
                'sessions' => [
                    [
                        'session_date' => '2026-05-20',
                        'duration_minutes' => 45,
                        'pain_level_before' => 7,
                        'pain_level_after' => 5,
                        'progression_evaluation' => 'Stable',
                        'treatment' => 'Lumbar traction, soft tissue release of piriformis, pelvic tilts',
                        'feedback' => 'Felt relief after spinal decompression.',
                        'notes' => 'Patient tolerated treatment well with immediate reduction in localized tension.',
                    ],
                    [
                        'session_date' => '2026-06-03',
                        'duration_minutes' => 45,
                        'pain_level_before' => 6,
                        'pain_level_after' => 4,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Core stabilization, bird-dog, dead-bug progressions, glute bridges',
                        'feedback' => 'Sitting at work is noticeably more comfortable.',
                        'notes' => 'Pain levels down. Lumbar active flexion improved by 15 degrees.',
                    ],
                    [
                        'session_date' => '2026-06-25',
                        'duration_minutes' => 40,
                        'pain_level_before' => 5,
                        'pain_level_after' => 3,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Resistance band hip hinge drills, cat-camel mobilizations',
                        'feedback' => 'Walking 30 minutes without pain flare-ups.',
                        'notes' => 'No radicular symptoms reported during the last week.',
                    ],
                    [
                        'session_date' => '2026-07-22',
                        'duration_minutes' => 40,
                        'pain_level_before' => 4,
                        'pain_level_after' => 2,
                        'progression_evaluation' => 'Excellent progress',
                        'treatment' => 'Dynamic spinal stabilization, weighted carries, home exercise progression',
                        'feedback' => 'Feeling confident returning to gym workouts.',
                        'notes' => 'Full lumbar range of motion restored. Maintaining good postural awareness.',
                    ],
                ],
            ],
            [
                'title' => 'Right Shoulder Recovery',
                'diagnose' => 'Supraspinatus tendinitis and rotator cuff strain',
                'injury_type' => 'Acute',
                'body_area' => 'Shoulder',
                'severity' => 'mild',
                'cause' => 'Overhead gym lifting injury',
                'chief_complaint' => 'Sharp anterolateral shoulder pain on abduction above 90 degrees',
                'injury_date' => '2026-01-20',
                'end_date' => '2026-03-25',
                'status' => 'closed',
                'notes' => 'Completed full rotator cuff rehabilitation protocol. Full return to overhead sports.',
                'discharge_summary' => 'Goals met. Pain-free active abduction and external rotation. Discharged with home maintenance routine.',
                'sessions' => [
                    [
                        'session_date' => '2026-01-28',
                        'duration_minutes' => 45,
                        'pain_level_before' => 6,
                        'pain_level_after' => 4,
                        'progression_evaluation' => 'Stable',
                        'treatment' => 'Glenohumeral joint mobilization, rotator cuff isometric external rotation',
                        'feedback' => 'Aching reduced after icing and gentle mobilizations.',
                        'notes' => 'Initial session. Gentle passive ROM within pain-free arc.',
                    ],
                    [
                        'session_date' => '2026-02-18',
                        'duration_minutes' => 40,
                        'pain_level_before' => 4,
                        'pain_level_after' => 2,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Scapular retraction with resistance tubing, prone Y-T-W raises',
                        'feedback' => 'Able to sleep on right side without waking up.',
                        'notes' => 'Pain-free arc extended to 120 degrees of abduction.',
                    ],
                    [
                        'session_date' => '2026-03-22',
                        'duration_minutes' => 35,
                        'pain_level_before' => 2,
                        'pain_level_after' => 0,
                        'progression_evaluation' => 'Excellent progress',
                        'treatment' => 'Functional overhead stability, plyometric ball toss, discharge evaluation',
                        'feedback' => 'Zero pain during daily tasks.',
                        'notes' => 'Full pain-free overhead reach. Strength 5/5 across all rotator cuff muscles.',
                    ],
                ],
            ],
        ],
        'patient2@example.com' => [
            [
                'title' => 'Left Knee Rehabilitation',
                'diagnose' => 'Patellofemoral pain syndrome and meniscus strain',
                'injury_type' => 'Chronic',
                'body_area' => 'Knee',
                'severity' => 'moderate',
                'cause' => 'Increased running mileage without adequate rest',
                'chief_complaint' => 'Anterior knee pain provoked by stairs and deep squats',
                'injury_date' => '2026-02-10',
                'end_date' => null,
                'status' => 'active',
                'notes' => 'Focus on vastus medialis oblique activation, hip abductor strengthening, and patellar tracking.',
                'sessions' => [
                    [
                        'session_date' => '2026-02-24',
                        'duration_minutes' => 45,
                        'pain_level_before' => 7,
                        'pain_level_after' => 5,
                        'progression_evaluation' => 'Stable',
                        'treatment' => 'Patellar taping, open chain knee extension with terminal hold, ice application',
                        'feedback' => 'Taping helped relieve pressure when walking down stairs.',
                        'notes' => 'Patellar tracking alignment improved immediately with McConnell taping.',
                    ],
                    [
                        'session_date' => '2026-03-24',
                        'duration_minutes' => 45,
                        'pain_level_before' => 6,
                        'pain_level_after' => 4,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Clamshells with resistance band, Romanian deadlifts, stationary cycle warm-up',
                        'feedback' => 'Stairs are getting easier without sharp pinching.',
                        'notes' => 'Gluteus medius recruitment markedly improved. Less crepitus reported.',
                    ],
                    [
                        'session_date' => '2026-05-12',
                        'duration_minutes' => 40,
                        'pain_level_before' => 4,
                        'pain_level_after' => 2,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Single-leg squats to box, eccentric step-downs, dynamic balance board drills',
                        'feedback' => 'Jogged 15 minutes on treadmill with zero pain.',
                        'notes' => 'Good eccentric control. Knee flexion range is symmetrical to right leg.',
                    ],
                    [
                        'session_date' => '2026-07-08',
                        'duration_minutes' => 40,
                        'pain_level_before' => 3,
                        'pain_level_after' => 1,
                        'progression_evaluation' => 'Excellent progress',
                        'treatment' => 'Agility ladder drills, plyometric box jumps with soft landing mechanics',
                        'feedback' => 'Knee feels stable and strong during all activities.',
                        'notes' => 'Single-leg hop test shows 90% symmetry. Ready for sports return.',
                    ],
                ],
            ],
        ],
        'patient3@example.com' => [
            [
                'title' => 'Cervical Mobility Program',
                'diagnose' => 'Cervical postural syndrome and upper trapezius spasm',
                'injury_type' => 'Chronic',
                'body_area' => 'Neck',
                'severity' => 'mild',
                'cause' => 'Prolonged laptop use with forward head carriage',
                'chief_complaint' => 'Neck stiffness and tension headaches aggravated in the afternoon',
                'injury_date' => '2026-04-02',
                'end_date' => null,
                'status' => 'active',
                'notes' => 'Cervical retraction exercises, thoracic extension, ergonomic workstation modification.',
                'sessions' => [
                    [
                        'session_date' => '2026-04-16',
                        'duration_minutes' => 40,
                        'pain_level_before' => 6,
                        'pain_level_after' => 3,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Manual cervical traction, suboccipital release, deep cervical flexor training',
                        'feedback' => 'Headache disappeared right after the session.',
                        'notes' => 'Immediate relief of occipital headache following suboccipital decompression.',
                    ],
                    [
                        'session_date' => '2026-05-28',
                        'duration_minutes' => 40,
                        'pain_level_before' => 4,
                        'pain_level_after' => 2,
                        'progression_evaluation' => 'Improving',
                        'treatment' => 'Thoracic foam roller extension, chin tucks with resistance band, doorway pectoral stretch',
                        'feedback' => 'Posture feels more natural; no afternoon headaches.',
                        'notes' => 'Cervical rotation increased by 10 degrees bilaterally. Less trapezius guarding.',
                    ],
                    [
                        'session_date' => '2026-07-09',
                        'duration_minutes' => 35,
                        'pain_level_before' => 3,
                        'pain_level_after' => 1,
                        'progression_evaluation' => 'Excellent progress',
                        'treatment' => 'Serratus anterior wall slides, ergonomic posture audit, functional upper body strength',
                        'feedback' => 'Feeling fantastic, ergonomic monitor stand made a huge difference.',
                        'notes' => 'Patient maintaining proper posture during work hours. Symptom-free for 3 consecutive weeks.',
                    ],
                ],
            ],
        ],
    ];

    public function run(): void
    {
        $therapistUser = User::query()
            ->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)
            ->first();

        if ($therapistUser === null) {
            $this->command?->warn(
                'Demo therapist "'.DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL.'" not found. Run DemoTherapistAccountSeeder first.',
            );

            return;
        }

        $therapistUserId = (int) $therapistUser->id;
        $totalCases = 0;
        $totalSessions = 0;

        foreach (self::PATIENT_CASES as $patientEmail => $cases) {
            $patientUser = User::query()->where('email', $patientEmail)->first();

            if ($patientUser === null) {
                $this->command?->warn('Patient "'.$patientEmail.'" not found. Skipping cases for this patient.');

                continue;
            }

            // Ensure patient link exists for this therapist
            $patient = Patient::query()
                ->where('user_id', $patientUser->id)
                ->where('therapist_id', $therapistUserId)
                ->first();

            if ($patient === null) {
                $this->command?->warn('Patient relationship for "'.$patientEmail.'" not found under therapist. Skipping.');

                continue;
            }

            foreach ($cases as $caseSpec) {
                $case = Injury::query()->updateOrCreate(
                    [
                        'user_id' => $patientUser->id,
                        'therapist_id' => $therapistUserId,
                        'title' => $caseSpec['title'],
                    ],
                    [
                        'diagnose' => $caseSpec['diagnose'],
                        'injury_type' => $caseSpec['injury_type'],
                        'body_area' => $caseSpec['body_area'],
                        'severity' => $caseSpec['severity'],
                        'cause' => $caseSpec['cause'],
                        'chief_complaint' => $caseSpec['chief_complaint'],
                        'injury_date' => $caseSpec['injury_date'],
                        'end_date' => $caseSpec['end_date'],
                        'status' => $caseSpec['status'],
                        'notes' => $caseSpec['notes'],
                        'discharge_summary' => $caseSpec['discharge_summary'] ?? null,
                    ],
                );

                $totalCases++;

                foreach ($caseSpec['sessions'] as $sessionSpec) {
                    WorkoutSession::query()->updateOrCreate(
                        [
                            'injury_id' => $case->id,
                            'therapist_id' => $therapistUserId,
                            'session_date' => $sessionSpec['session_date'],
                        ],
                        [
                            'duration_minutes' => $sessionSpec['duration_minutes'],
                            'pain_level_before' => $sessionSpec['pain_level_before'],
                            'pain_level_after' => $sessionSpec['pain_level_after'],
                            'progression_evaluation' => $sessionSpec['progression_evaluation'],
                            'treatment' => $sessionSpec['treatment'],
                            'feedback' => $sessionSpec['feedback'],
                            'notes' => $sessionSpec['notes'],
                        ],
                    );

                    $totalSessions++;
                }
            }
        }

        $this->command?->info("Seeded {$totalCases} clinical cases and {$totalSessions} workout sessions for demo patients.");
    }
}
