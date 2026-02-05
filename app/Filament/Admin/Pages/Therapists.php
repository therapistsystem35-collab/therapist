<?php

namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;

class Therapists extends Page
{
    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-user-group';
    }

    protected static ?string $navigationLabel = 'Therapists';

    protected static ?int $navigationSort = 1;

    public function getTitle(): string
    {
        return 'Therapists';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    Text::make('Manage your physiotherapy team.')->size(TextSize::Small)->color('gray'),
                    Html::make(fn () => $this->getTherapistsTableHtml()),
                ]),
        ]);
    }

    /** UI only – static mock data */
    protected function getTherapistsTableHtml(): string
    {
        $header = '<div style="background:#fff;border-radius:0.75rem;box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:1rem;margin-bottom:1rem;display:flex;flex-wrap:wrap;align-items:center;gap:1rem;">
            <input type="text" placeholder="Search therapists by name, email, or specialization..." style="flex:1;min-width:200px;border:1px solid #d1d5db;border-radius:0.5rem;padding:0.5rem 0.75rem;font-size:0.875rem;" readonly>
            <span style="display:inline-block;background:#3E6AB3;color:#fff;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;font-weight:500;">Add Therapist</span>
        </div>';

        $rows = [
            ['initials' => 'DMC', 'name' => 'Dr. Michael Chen', 'email' => 'michael.chen@clinic.com', 'spec' => 'Sports Injury', 'patients' => 8, 'status' => 'Active', 'joined' => 'Jan 2024'],
            ['initials' => 'ER', 'name' => 'Dr. Emily Rodriguez', 'email' => 'emily.r@clinic.com', 'spec' => 'Orthopedic', 'patients' => 6, 'status' => 'Active', 'joined' => 'Jan 2024'],
            ['initials' => 'JW', 'name' => 'Dr. James Wilson', 'email' => 'james.w@clinic.com', 'spec' => 'Neurological', 'patients' => 5, 'status' => 'Active', 'joined' => 'Feb 2024'],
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
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['spec']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;font-weight:500;color:#111827;">' . (int) $r['patients'] . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;"><span style="display:inline-block;padding:0.25rem 0.5rem;border-radius:9999px;font-size:0.75rem;font-weight:500;' . $badgeStyle . '">' . e($r['status']) . '</span></td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;font-size:0.875rem;color:#6b7280;">' . e($r['joined']) . '</td>';
            $trs .= '<td style="padding:0.75rem 1rem;white-space:nowrap;"><span style="display:inline-block;margin-right:0.25rem;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;border:1px solid #3E6AB3;color:#3E6AB3;background:transparent;">Edit</span><span style="display:inline-block;padding:0.375rem 0.75rem;border-radius:0.5rem;font-size:0.875rem;border:1px solid #3E6AB3;color:#3E6AB3;background:transparent;">View</span></td>';
            $trs .= '</tr>';
        }

        $table = '<div style="background:#fff;border-radius:0.75rem;box-shadow:0 1px 3px rgba(0,0,0,0.08);overflow:hidden;"><div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;table-layout:auto;"><thead><tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0;"><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Avatar</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Therapist Name</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Email</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Specialization</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Patients</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Status</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Joined</th><th style="padding:0.75rem 1rem;text-align:left;font-size:0.75rem;font-weight:600;text-transform:uppercase;letter-spacing:0.05em;color:#64748b;">Actions</th></tr></thead><tbody style="background:#fff;">' . $trs . '</tbody></table></div></div>';

        return '<div style="display:flex;flex-direction:column;gap:1rem;">' . $header . $table . '</div>';
    }
}
