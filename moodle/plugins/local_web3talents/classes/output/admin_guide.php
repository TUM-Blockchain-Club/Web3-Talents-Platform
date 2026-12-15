<?php
namespace local_web3talents\output;

defined('MOODLE_INTERNAL') || die();

/** Printable instructions, deliberately independent of live course records and credentials. */
final class admin_guide {
    public const FILENAME = 'web3-talents-admin-guide.pdf';

    public static function render(\TCPDF $pdf, string $dashboardurl): string {
        $pages = [
            [
                'Set up a cohort', '01  /  BEFORE ENROLMENT',
                'Start at Admin dashboard. The weekly steps operate on one configured course. First make sure it is the course you intend to run.',
                [
                    ['Create or select the course', 'For a new intake, open Site administration > Courses > Manage courses and categories. Select the category, create the course and give it a unique shortname. If the course already exists, use it rather than creating a duplicate.'],
                    ['Connect the dashboard', 'In Advanced tools & settings > Web3 Talents settings, enter the exact Fundamentals course shortname and check that workflows are enabled. Save, return to the dashboard and select Open course. Verify the course name before enrolling anyone. Switching this setting redirects the shared dashboard; coordinate the handover if another cohort is still running.'],
                    ['Prepare the course home', 'Expand Set up a cohort > Course settings to check the course dates and visibility. In the course, check the Overview links: the participant guide, student Zoom link, recordings and communication channel. Verify each topic, its four named subtopics and the worksheet release dates for this intake.'],
                    ['Prepare the live sessions', 'In site administration, open Web3 Talents > Each week > Attendance. Check lecture and presentation dates against the cohort calendar and create missing sessions. Use clear names such as Topic 1 Lecture and Topic 1 Presentations. Ask mentors to record availability for the presentation dates.'],
                ],
                'Before sending invitations', 'Open the course as an enrolled test participant if available. Confirm that the course is visible, the student meeting link is correct, and restricted worksheets and mentor tools are not exposed early.',
            ],
            [
                'Enrol people and form teams', '02  /  BEFORE THE FIRST TOPIC ROUND',
                'A Moodle account, a course enrolment and a team are three different things. Verify them in that order.',
                [
                    ['Add participants or review applications', 'For a direct enrolment, open Participant account setup > Add participant. Enter the name and email, select the course, review and confirm. The setup email is optional when enabled. For applicants, use Set up a cohort > Applications: the second authorised approval triggers account setup if there are no objections. Check the invitation status before resending.'],
                    ['Check roles and activation', 'Under Set up a cohort > Participants and mentors, check that participants are enrolled as students and mentors have the course mentor role, not site administrator. Open Participant account setup for the activated and pending lists. If someone can sign in but sees no course, check their active enrolment in the intended course before creating another account.'],
                    ['Generate a private team draft', 'Open Create teams > Automatic team draft and generate a draft. It uses activated participants, including eligible manual enrolments, and aims for teams of three. Review leftover pairs or teams of four. Move or swap names, save the changes and review the refreshed preview. Reshuffling replaces the draft, not the live teams.'],
                    ['Activate only when ready', 'Confirm the reviewed draft and select Activate reviewed teams. Students can now check My team. Activation does not send an email or open a topic round. An open topic round blocks activation; if the roster changed during review, generate a fresh draft. Use the collapsed Team sets list to inspect teams or the manual form to enter a whole set yourself.'],
                ],
                'For a late joiner', 'Check account activation and team membership separately: joining the course does not add someone to an already active team. Review the current topic round and room assignments before replacing any live teams.',
            ],
            [
                'Run the topic round and assign rooms', '03  /  EACH TOPIC',
                'A team prepares one subtopic together. A breakout room brings teams together to present different subtopics to one mentor.',
                [
                    ['Step 1: Create topic round', 'With a team set active, choose the course topic and select Preview topic round. Check its title, four choices, team slots and voting duration (default: 24 hours). Slots count teams, not people. If the topic is missing, check its four named, visible subsections or use Enter a topic round manually. Only Open topic round starts voting.'],
                    ['Let teams choose, then finalize', 'Direct students to Choose weekly topic. One teammate chooses for the whole team; teammates can see the shared choice and who last changed it. Check the closing time before using Finalize now, which ends voting early. A finalized round is required before rooms can be generated.'],
                    ['Step 2: Assign rooms and mentors', 'Select the finalized round, check the room count and select the correct presentation session and date. Generate rooms, then review the teams, topics and mentor beside every room. Automatic assignment uses mentors marked available for that session. If a room is uncovered, arrange coverage, update availability and fill the vacant room.'],
                    ['Verify and export', 'Students can check My room assignment for their room and assigned mentor. Download the internal Excel sheet to brief organisers: the mentor roster is at the bottom. Download the separate Zoom CSV for breakout pre-assignment; it maps people to rooms by email. After moving a team or changing a mentor, download fresh exports for the host.'],
                ],
                'Do not regenerate to check a room', 'Open the existing assignments instead. Regeneration replaces the allocation; if grades already exist, Moodle asks whether to discard them. Cancel unless that loss is intentional.',
            ],
            [
                'Host, grade and close out', '04  /  LIVE SESSION AND FOLLOW-UP',
                'Use the student meeting link for participants, the host control for the organiser, and Moodle for the official course records.',
                [
                    ['Before opening breakout rooms', 'An authorised site admin can use Step 3: Start Zoom as host when enabled. Never forward a host link; direct participants to Join live session on Zoom in the course. Use the Zoom CSV for pre-assignment. If someone is not matched, check their signed-in Zoom email and use the internal room sheet to place them manually.'],
                    ['During presentations', 'Mentors open Mentor tools > Grading and attendance for their assigned room. Record attendance separately from the individual score. Use the Mentor Guide rubric: engagement up to 1, presentation up to 3, visuals up to 2. Half-points are supported. Add feedback and save. An absence score does not mark a participant present. Lectures do not receive presentation scores.'],
                    ['Review outcomes', 'On the dashboard, open Presentation grades below Create teams. Search by name or email, or filter by session. Total points and Average / 6 use recorded presentation scores across all presentations. A dash means not recorded; 0.0 is a recorded zero. Follow up with the assigned mentor about missing entries rather than treating blanks as absences.'],
                    ['Prepare the next topic', 'Post the recording in Recordings and check the next worksheet release. Mentors can share optional files in Supplementary resources > Supplementary materials using Edit. Reuse the active teams for the next topic round unless a rotation is planned. At the end of the course, reconcile attendance, grades and mentor feedback before the organising team reviews certificates.'],
                ],
                'If a mentor sees no roster', 'Check the presentation date and the mentor saved against that room in Assign rooms and mentors. Availability alone is not an assignment. A Zoom attendance match is not a presentation grade.',
            ],
        ];
        // Screens captured from Moodle with a synthetic course, never a live roster.
        // Each chapter is immediately followed by its corresponding click-through page.
        $walkthroughs = [
            [
                ['menus', 'Find the setup menus', 'Below the weekly cards, click a section heading to expand it. Start with Set up a cohort; use Advanced tools & settings to connect a new course.'],
                ['settings', 'Open the plugin settings', 'Under Advanced tools & settings, click Web3 Talents settings. This controls which course the shared admin dashboard operates on.'],
                ['shortname', 'Point the dashboard at the right course', 'Enter the exact course shortname and save. Return to the dashboard and click Open course to verify the destination before enrolling anyone.'],
                ['cohort', 'Check the course itself', 'Under Set up a cohort, click Course settings to check the dates and visibility. Use Participants and mentors in the same section to check roles.'],
            ],
            [
                ['enrol', 'Enrol a participant', 'Expand Participant account setup and click Add participant. This is the direct route for someone who did not apply through the application form.'],
                ['course-field', 'Choose the enrolment destination', 'Select the correct course, enter the name and email, then preview and confirm. Do not rely on the preselected course when managing multiple intakes.'],
                ['teams-grades', 'Open the team workspace', 'Click Create teams below the weekly steps, then choose Automatic team draft. The separate Presentation grades card is for reviewing scores later.'],
                ['draft', 'Generate, review, then activate', 'Generate team draft makes a private preview. Review or move team members, save any changes, then use Activate reviewed teams only when the roster is ready.'],
            ],
            [
                ['weekly', 'Start with the numbered cards', 'Step 1 opens the topic round tools. Once voting has ended, Step 2 opens room and mentor assignments. Step 3 is the site-admin host control, not a participant link.'],
                ['poll', 'Choose the topic and preview', 'Select a course topic, then click Preview topic round. This loads the topic and its four choices without allowing votes yet.'],
                ['open-poll', 'Open voting deliberately', 'Check the four choices and the duration in hours. Click Open topic round when the teams should be allowed to vote.'],
                ['rooms', 'Generate rooms for the correct presentation', 'After the topic round is finalized, check the presentation session, mentor availability count and number of rooms before clicking Generate rooms.'],
            ],
            [
                ['exports', 'Give the host the room assignments', 'In Step 2, expand Room assignments and exports after generation. The internal sheet is for organisers; the Zoom CSV is for breakout pre-assignment.'],
                ['mentor', 'Record attendance and scores', 'Mentors open Grading and attendance from their course tools. Admins can reach the same page under Mentor tasks. Attendance and the presentation score are separate entries.'],
                ['grades', 'Review the course results', 'Open Presentation grades on the dashboard. Search for a participant or select a presentation, then apply the filter. Total points uses recorded scores only.'],
                ['totals', 'Read the report or open a scoring sheet', 'Read Total points alongside Scores recorded. Under a presentation date, click Open grading to inspect that session. A blank score is not a recorded zero.'],
            ],
        ];
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 16, 20);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle('Web3 Talents | Admin dashboard and cohort guide');
        $pdf->SetAuthor('Web3 Talents');
        foreach ($pages as $i => [$title, $stage, $intro, $steps, $tiptitle, $tip]) {
            $pdf->AddPage();
            $pdf->SetTextColor(72, 48, 143);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(100, 6, 'WEB3 TALENTS   /   ADMIN GUIDE');
            $pdf->Cell(70, 6, 'Open admin dashboard', 0, 1, 'R', false, $dashboardurl);
            $pdf->SetDrawColor(210, 204, 230);
            $pdf->Line(20, 26, 190, 26);
            $pdf->SetY(34);
            $pdf->Cell(0, 7, $stage, 0, 1);
            $pdf->SetTextColor(28, 24, 49);
            $pdf->SetFont('helvetica', 'B', 25);
            $pdf->MultiCell(0, 12, $title, 0, 'L');
            $pdf->SetFont('helvetica', '', 12);
            $pdf->MultiCell(0, 7, $intro, 0, 'L');
            $pdf->Ln(6);
            foreach ($steps as $n => [$heading, $body]) {
                $y = $pdf->GetY();
                $pdf->SetFillColor(239, 234, 249);
                $pdf->SetTextColor(72, 48, 143);
                $pdf->SetFont('helvetica', 'B', 11);
                $pdf->Cell(9, 8, (string)($n + 1), 0, 0, 'C', true);
                $pdf->SetXY(33, $y);
                $pdf->SetTextColor(28, 24, 49);
                $pdf->SetFont('helvetica', 'B', 14);
                $pdf->Cell(157, 8, $heading, 0, 1);
                $pdf->SetX(33);
                $pdf->SetFont('helvetica', '', 12);
                $pdf->MultiCell(157, 5, $body, 0, 'L');
                $pdf->Ln(6);
            }
            $y = max(234, $pdf->GetY() + 2);
            $pdf->Line(20, $y, 190, $y);
            $pdf->SetY($y);
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->SetTextColor(72, 48, 143);
            $pdf->Cell(0, 8, $tiptitle, 0, 1);
            $pdf->SetFont('helvetica', '', 11);
            $pdf->SetTextColor(28, 24, 49);
            $pdf->MultiCell(0, 5, $tip, 0, 'L');
            if ($pdf->GetY() > 278) {
                throw new \RuntimeException('Admin guide content exceeds its print area: ' . $title);
            }
            self::footer($pdf, count($pages) * 2);
            $pdf->AddPage();
            $pdf->SetTextColor(72, 48, 143);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(100, 6, 'WEB3 TALENTS   /   CLICK GUIDE');
            $pdf->Cell(70, 6, 'Open admin dashboard', 0, 1, 'R', false, $dashboardurl);
            $pdf->Line(20, 26, 190, 26);
            $pdf->SetY(32);
            $pdf->SetFont('helvetica', 'B', 21);
            $pdf->Cell(0, 11, $title, 0, 1);
            $pdf->SetFont('helvetica', '', 11);
            $pdf->Cell(0, 7, 'Training dashboard screenshots. Outlined controls show where to click.', 0, 1);
            $panels = $walkthroughs[$i];
            $height = 221 / count($panels);
            foreach ($panels as $n => [$image, $caption, $action]) {
                $top = 55 + $n * $height;
                $pdf->SetY($top);
                $pdf->SetTextColor(28, 24, 49);
                $pdf->SetFont('helvetica', 'B', 14);
                $pdf->Cell(0, 7, ($n + 1) . '. ' . $caption, 0, 1);
                $pdf->SetFont('helvetica', '', 11);
                $pdf->MultiCell(170, 5, $action, 0, 'L');
                $imgtop = $pdf->GetY() + 2;
                $path = __DIR__ . '/../../pix/guide/' . $image . '.png';
                [$w, $h] = getimagesize($path);
                // Preserve both aspect ratio and a consistent maximum text magnification.
                $scale = min(170 / $w, ($top + $height - 5 - $imgtop) / $h, 0.21);
                $pdf->Image($path, 20, $imgtop, $w * $scale, $h * $scale, 'PNG');
                if ($n < count($panels) - 1) {
                    $pdf->Line(20, $top + $height - 2, 190, $top + $height - 2);
                }
            }
            self::footer($pdf, count($pages) * 2);
        }
        return $pdf->Output(self::FILENAME, 'S');
    }

    private static function footer(\TCPDF $pdf, int $total): void {
        $pdf->SetDrawColor(210, 204, 230);
        $pdf->Line(20, 280, 190, 280);
        $pdf->SetY(282);
        $pdf->SetTextColor(28, 24, 49);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(100, 6, 'Dashboard and cohort operations   /   December 2026');
        $pdf->Cell(70, 6, $pdf->getPage() . ' / ' . $total, 0, 0, 'R');
    }
}
