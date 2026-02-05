<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;

class Patients extends Page
{
    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-users';
    }

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 2;

    public function getTitle(): string
    {
        return 'Patients';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('View and manage patients across therapists.')->size(TextSize::Small)->color('gray'),
                    Html::make(fn () => $this->getPatientsTableHtml()),
                ]),
        ]);
    }

    /** UI only – static mock data */
    protected function getPatientsTableHtml(): string
    {
        $rows = [
            ['initials' => 'JA', 'name' => 'John Anderson', 'email' => 'john.a@email.com', 'gender' => 'Male', 'condition' => 'Lower back pain', 'therapist' => 'Dr. Michael Chen', 'status' => 'Active', 'last' => 'Feb 3, 2026'],
            ['initials' => 'SM', 'name' => 'Sarah Mitchell', 'email' => 'sarah.m@email.com', 'gender' => 'Female', 'condition' => 'Knee rehabilitation', 'therapist' => 'Dr. Emily Rodriguez', 'status' => 'Active', 'last' => 'Feb 2, 2026'],
            ['initials' => 'RW', 'name' => 'Robert Wilson', 'email' => 'robert.w@email.com', 'gender' => 'Male', 'condition' => 'Shoulder injury', 'therapist' => 'Dr. Michael Chen', 'status' => 'Inactive', 'last' => 'Jan 28, 2026'],
            ['initials' => 'LP', 'name' => 'Lisa Park', 'email' => 'lisa.p@email.com', 'gender' => 'Female', 'condition' => 'Neck pain', 'therapist' => 'Dr. James Wilson', 'status' => 'Active', 'last' => 'Feb 4, 2026'],
        ];

        $trs = '';
        foreach ($rows as $r) {
            $badgeStyle = $r['status'] === 'Active'
                ? 'background:rgba(22,163,74,0.15);color:#16A34A;'
                : 'background:#f1f5f9;color:#64748b;';
            $trs .= '<tr style="border-bottom:1px solid #e2e8f0;">';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;vertical-align:middle;"><span style="display:inline-flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;border-radius:9999px;background:#3E6AB3;color:#fff;font-size:0.75rem;font-weight:600;">' . e($r['initials']) . '</span></td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-weight:500;color:#111827;">' . e($r['name']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['email']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['gender']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;font-size:0.875rem;color:#6b7280;">' . e($r['condition']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['therapist']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;"><span style="display:inline-block;padding:0.25rem 0.5rem;border-radius:9999px;font-size:0.75rem;font-weight:500;' . $badgeStyle . '">' . e($r['status']) . '</span></td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['last']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;"><span style="display:inline-block;margin-right:0.25rem;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;border:1px solid #3E6AB3;color:#3E6AB3;background:transparent;">Edit</span><span style="display:inline-block;margin-right:0.25rem;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;border:1px solid #3E6AB3;color:#3E6AB3;background:transparent;">View</span><span style="display:inline-block;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;border:1px solid #3E6AB3;color:#3E6AB3;background:transparent;">Delete</span></td>';
            $trs .= '</tr>';
        }

        $table = '<div style="background:#fff;border-radius:0.75rem;box-shadow:0 1px 3px rgba(0,0,0,0.08);overflow:hidden;"><div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;table-layout:auto;"><thead><tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0;"><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Avatar</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Patient Name</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Email</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Gender</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Condition</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Assigned Therapist</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Status</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Last Session</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Actions</th></tr></thead><tbody style="background:#fff;">' . $trs . '</tbody></table></div></div>';

        return '<div>' . $table . '</div>';
    }
}
