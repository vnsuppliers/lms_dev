<?php

namespace App\Http\Controllers;

use App\Models\Asigneduser;
use App\Models\Assessment_results;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course_documents;
use App\Models\Courses;
use App\Models\ExamAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

class ReassignedCourseHistoryController extends Controller
{
    /**
     * Render the Reassigned Courses history tab for a user in User Management.
     */
    public function index(Request $request)
    {
        $userId = (int) $request->query('user_id');
        if ($userId <= 0) {
            return response()->json(['html' => '<div class="p-4 text-center text-muted">Please select a user.</div>']);
        }

        // Active course IDs currently assigned to this user
        $activeAssignments = Asigneduser::where('user_id', $userId)
            ->orderByDesc('id')
            ->get()
            ->keyBy('course_id');

        $activeCourseIds = $activeAssignments->keys()->toArray();

        // Previous (soft-deleted) assignments for courses that have been reassigned to this user
        $trashedAssignments = Asigneduser::onlyTrashed()
            ->with(['course_details.assessments', 'course_details.assignment_exam.assignment_exam_name', 'category_details'])
            ->where('user_id', $userId)
            ->when(!empty($activeCourseIds), function ($q) use ($activeCourseIds) {
                $q->whereIn('course_id', $activeCourseIds);
            }, function ($q) {
                $q->whereRaw('1 = 0');
            })
            ->whereHas('course_details')
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->get();

        $trashedIds = $trashedAssignments->pluck('id')->toArray();

        // Preload previous assessment & exam attempts strictly by trashed assign_id
        $allPreviousAssessments = !empty($trashedIds)
            ? Assessment_results::whereIn('assign_id', $trashedIds)
                ->whereNull('deleted_at')
                ->orderBy('id', 'asc')
                ->get()
                ->groupBy('assign_id')
            : collect();

        $allPreviousExamAttempts = !empty($trashedIds)
            ? ExamAttempt::with('exam_details')
                ->whereIn('assigned_id', $trashedIds)
                ->orderBy('id', 'asc')
                ->get()
                ->groupBy('assigned_id')
            : collect();

        $reassignedHistory = $trashedAssignments->groupBy('course_id')->map(function ($courseTrashedList) use ($userId, $activeAssignments, $allPreviousAssessments, $allPreviousExamAttempts) {
            $trashed = $courseTrashedList->first();
            $course = $trashed->course_details;
            $currentAssignment = $activeAssignments->get($trashed->course_id);

            $prevResults = $courseTrashedList->flatMap(function ($t) use ($allPreviousAssessments) {
                return $allPreviousAssessments->get($t->id, collect());
            })->sortBy('id')->values();

            $prevExams = $courseTrashedList->flatMap(function ($t) use ($allPreviousExamAttempts) {
                return $allPreviousExamAttempts->get($t->id, collect());
            })->sortBy('id')->values();

            // Map document IDs (including deleted/inactive ones) for display + View Result link
            $docsMap = Course_documents::whereIn('id', $prevResults->pluck('course_document_id')->filter()->unique())
                ->get()
                ->keyBy('id');

            $assessmentBaseUrl = config('app.assessment_url', env('ASSESSMENT_URL', 'https://assessment.digicat.ai'));
            $trashedUser = $trashed->users_data ?: \App\Models\User::find($userId);

            $fallbackAssessmentDoc = $course->assessments->first(fn ($a) => !empty($a->file_path))
                ?: Course_documents::where('course_id', $course->id)->where('type', 6)->whereNotNull('file_path')->where('file_path', '!=', '')->first();

            // Group previous assessment attempts by assessment name (so 1 assessment = 1 row with total attempts count)
            $groupedAssessments = $prevResults->groupBy(function ($res) use ($docsMap, $fallbackAssessmentDoc, $course) {
                $doc = $docsMap->get($res->course_document_id);
                $name = trim($doc->file_name ?? ($fallbackAssessmentDoc->file_name ?? ''));
                if ($name === '') {
                    $name = ($course->course_name ?? 'Course') . ' Assessment';
                }
                return strtolower($name);
            });

            $assessmentItems = $groupedAssessments->map(function ($group) use ($docsMap, $assessmentBaseUrl, $trashedUser, $trashed, $course) {
                $sorted = $group->sortBy('id')->values();
                $attemptCount = $sorted->count();
                $passedAttempt = $sorted->first(fn ($att) => $att->hasPassed());
                $displayRes = $passedAttempt ?: $sorted->last();
                $rowAssignId = $displayRes->assign_id ?: $trashed->id;

                $doc = $docsMap->get($displayRes->course_document_id) ?: $docsMap->get($sorted->last()->course_document_id);
                $fallbackDoc = (!$doc || empty($doc->file_path))
                    ? ($course->assessments->first(fn ($a) => !empty($a->file_path))
                        ?: Course_documents::where('course_id', $course->id)->where('type', 6)->whereNotNull('file_path')->where('file_path', '!=', '')->first())
                    : $doc;
                $displayName = trim($doc->file_name ?? ($fallbackDoc->file_name ?? ''));
                if ($displayName === '') {
                    $displayName = ($course->course_name ?? 'Course') . ' Assessment';
                }

                $payload = json_decode($displayRes->result_data ?? '', true);
                $resData = $payload['results'] ?? json_decode($displayRes->results ?? '', true);

                $scoreVal   = isset($resData['score']) && $resData['score'] !== '' ? $resData['score'] : (isset($resData['marks_earned']) && $resData['marks_earned'] !== '' ? $resData['marks_earned'] : null);
                $totalMarks = isset($resData['total_marks']) && $resData['total_marks'] !== '' ? $resData['total_marks'] : (isset($resData['total_questions']) && $resData['total_questions'] !== '' ? $resData['total_questions'] : null);
                $percentage = isset($resData['percentage']) && $resData['percentage'] !== '' ? $resData['percentage'] : null;

                if ($scoreVal !== null && $totalMarks !== null) {
                    $pctStr = ($percentage !== null) ? ' <span class="text-muted small">(' . round((float)$percentage, 1) . '%)</span>' : '';
                    $scoreHtml = '<span class="fw-bold" style="color: #212529;">' . e($scoreVal) . ' / ' . e($totalMarks) . '</span>' . $pctStr;
                } elseif ($percentage !== null) {
                    $scoreHtml = '<span class="fw-bold" style="color: #212529;">' . round((float)$percentage, 1) . '%</span>';
                } elseif ($scoreVal !== null) {
                    $scoreHtml = '<span class="fw-bold" style="color: #212529;">' . e($scoreVal) . '</span>';
                } else {
                    $scoreHtml = '<span class="text-muted small">-</span>';
                }

                $resultUrl = null;
                $linkDoc = ($doc && !empty($doc->file_path)) ? $doc : $fallbackDoc;
                if ($linkDoc && !empty($linkDoc->file_path) && !empty($displayRes->code) && $trashedUser) {
                    $linkParts = explode('/', $linkDoc->file_path);
                    if (!empty($linkParts[0]) && !empty($linkParts[1])) {
                        $resultPath = "{$linkParts[0]}/{$linkParts[1]}/results/{$displayRes->code}";
                        $resultUrl = rtrim($assessmentBaseUrl, '/') . '/start_assessment?' . http_build_query([
                            'url'        => $resultPath,
                            'email'      => $trashedUser->email,
                            'username'   => $trashedUser->username,
                            'first_name' => $trashedUser->first_name,
                            'last_name'  => $trashedUser->emp_id,
                            'course_id'  => $linkDoc->id,
                            'assign_id'  => $rowAssignId,
                            'return_url' => url('users?tab=2&userId=' . $trashedUser->id . '&open_tab=reassigned&course_id=' . $trashed->id),
                            'lms_url'    => url('/'),
                        ]);
                    }
                }

                $passed = (bool) $passedAttempt;

                return [
                    'assign_id'     => $rowAssignId,
                    'attempt_count' => $attemptCount,
                    'name'          => $displayName,
                    'score_html'    => $scoreHtml,
                    'status'        => $passed ? 'Passed' : ($resData['pass_or_fail'] ?? 'Failed'),
                    'passed'        => $passed,
                    'result_url'    => $resultUrl,
                    'completed_at'  => $displayRes->completed_at ?: $displayRes->created_at,
                ];
            })->values();

            $groupedExams = $prevExams->groupBy('exam_id');
            $examItems = $groupedExams->map(function ($group) use ($trashed) {
                $sorted = $group->sortBy('id')->values();
                $attemptCount = $sorted->count();
                $passedAttempt = $sorted->first(fn ($att) => strtolower(trim($att->exam_result ?? '')) === 'passed');
                $displayExam = $passedAttempt ?: $sorted->last();
                $resStr = trim($displayExam->exam_result ?? 'Not Attempted');
                $passed = strtolower($resStr) === 'passed';

                return [
                    'assign_id'     => $displayExam->assigned_id ?: $trashed->id,
                    'attempt_count' => $attemptCount,
                    'name'          => $displayExam->exam_details->name ?? 'Assignment Exam',
                    'status'        => $resStr,
                    'passed'        => $passed,
                    'completed_at'  => $displayExam->created_at,
                ];
            })->values();

            $wonCertificate = $courseTrashedList->contains(function ($t) use ($allPreviousAssessments, $allPreviousExamAttempts) {
                return ((int) $t->status === 3)
                    || $t->isCompletedAndPassed($allPreviousAssessments->get($t->id, collect()), $allPreviousExamAttempts->get($t->id, collect()));
            });

            return (object) [
                'trashed_assign'           => $trashed,
                'current_assign'           => $currentAssignment,
                'course'                   => $course,
                'category'                 => $trashed->category_details,
                'assessment_attempt_count' => $prevResults->count(),
                'assessment_items'         => $assessmentItems,
                'exam_attempt_count'       => $prevExams->count(),
                'exam_items'               => $examItems,
                'won_certificate'          => $wonCertificate,
            ];
        })->filter(function ($item) {
            return ($item->assessment_attempt_count + $item->exam_attempt_count) > 0 || $item->won_certificate;
        })->values();

        $html = view('admin.users.reassigned_courses_tab', compact('reassignedHistory'))->render();

        return response()->json(['html' => $html]);
    }

    /**
     * View certificate earned on a previous (trashed) assignment in modal.
     */
    public function viewCertificate(Request $request, $id)
    {
        $resolved = $this->resolveTrashedCertificateData((int) $id);
        if (isset($resolved['error'])) {
            return '<div class="p-4 text-center text-muted">' . e($resolved['error']) . '</div>';
        }

        $data        = $resolved['data'];
        $certificate = $resolved['certificate'];
        $siteLogo    = $resolved['siteLogo'];

        $html = $certificate->template_data->template_html ?: $certificate->template_data->template_pdf_html;
        $learnerName = trim(($data->users_data->first_name ?? '') . ' ' . ($data->users_data->last_name ?? ''));
        $content = str_replace('[Learner_name]', e($learnerName), $html);

        $courseName = e($data->course_details->course_name ?? '');
        $content = str_replace('[Course_name]', '<span class="certificate-course-name text-dark fw-bold">' . $courseName . '</span>', $content);

        $firstImageSrc = $this->getSiteLogoSrc($siteLogo);
        $content = str_replace('[first_image]', $firstImageSrc, $content);
        $content = str_replace('[second_image]', asset('public/images/certificate-logo.png'), $content);
        $content = str_replace('[first_link]', asset('public/vendors/css/bootstrap.min.css'), $content);
        $content = str_replace('[second_link]', asset('public/css/horizontal-layout/style.css'), $content);
        $content = str_replace('[third_link]', asset('public/css/horizontal-layout/lms.css'), $content);

        $issueDate = !empty($data->completed_on)
            ? date('d/m/Y', strtotime($data->completed_on))
            : (!empty($data->deleted_at) ? date('d/m/Y', strtotime($data->deleted_at)) : date('d/m/Y'));
        $content = str_replace('[issue_date]', $issueDate, $content);

        $signatureImage = $certificate->signature_image ?? null;
        $signatureDrawn = $certificate->signature_drawn ?? null;
        $signatureBlock = '';

        if (!empty($signatureDrawn)) {
            $signatureBlock = '
                <div class="sig-wrapper text-center position-relative" style="min-height: 90px; display: flex; align-items: center; justify-content: center;">
                    <img src="' . $signatureDrawn . '" style="display: block; width: auto; height: auto; max-width: 280px !important; max-height: 115px !important; object-fit: contain; margin: 0 auto;">
                </div>
            ';
            $content = str_replace('align-items: flex-end;', 'align-items: center;', $content);
            $content = str_replace('align-items:flex-end;', 'align-items:center;', $content);
        } elseif (!empty($signatureImage)) {
            $sigUrl = asset('storage/app/public/signature_images/' . $signatureImage);
            $signatureBlock = '
                <div class="sig-wrapper text-center position-relative" style="min-height: 80px; display: flex; flex-direction: column; align-items: center; justify-content: center;">
                    <img src="' . $sigUrl . '" style="display: block; width: auto; height: auto; max-width: 220px !important; max-height: 85px !important; object-fit: contain; margin: 0 auto;">
                    <div style="width: 100%; border-top: 2px solid black; margin-top: 6px;"></div>
                    <h5 class="mt-2" style="font-weight: 600;">Signature</h5>
                </div>
            ';
        } else {
            $signatureBlock = '
                <div class="sig-wrapper text-center">
                    <div style="min-height: 45px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 5px;">
                        <span style="font-size: 13px; color: #6c757d; font-style: italic;">Authorized Signature</span>
                    </div>
                    <div style="width: 100%; border-top: 2px solid black;"></div>
                    <h5 class="mt-2" style="font-weight: 600;">Signature</h5>
                </div>
            ';
        }

        $content = str_replace('[signature_image]', $signatureBlock, $content);

        return $content;
    }

    /**
     * Download PDF certificate earned on a previous (trashed) assignment.
     */
    public function downloadCertificate(Request $request, $id)
    {
        $resolved = $this->resolveTrashedCertificateData((int) $id);
        if (isset($resolved['error'])) {
            return redirect()->back()->with('error', $resolved['error']);
        }

        $data        = $resolved['data'];
        $certificate = $resolved['certificate'];
        $siteLogo    = $resolved['siteLogo'];

        $html = $certificate->template_data->template_pdf_html ?: $certificate->template_data->template_html;

        $firstImageSrc = $this->getSiteLogoSrc($siteLogo, true);
        $secondImagePath = public_path('images/certificate-logo.png');
        $secondImageSrc = file_exists($secondImagePath)
            ? 'data:image/' . pathinfo($secondImagePath, PATHINFO_EXTENSION) . ';base64,' . base64_encode(file_get_contents($secondImagePath))
            : '';

        $learnerName = trim(($data->users_data->first_name ?? '') . ' ' . ($data->users_data->last_name ?? ''));
        $content = str_replace('[Learner_name]', e($learnerName), $html);
        $content = str_replace('[Course_name]', e($data->course_details->course_name ?? ''), $content);
        $content = str_replace('[first_image]', $firstImageSrc, $content);
        $content = str_replace('[second_image]', $secondImageSrc, $content);
        $content = str_replace('[first_link]', public_path('vendors/css/bootstrap.min.css'), $content);
        $content = str_replace('[second_link]', public_path('css/horizontal-layout/style.css'), $content);
        $content = str_replace('[third_link]', public_path('css/horizontal-layout/lms.css'), $content);

        $formattedDate = !empty($data->completed_on)
            ? date('d/m/Y', strtotime($data->completed_on))
            : (!empty($data->deleted_at) ? date('d/m/Y', strtotime($data->deleted_at)) : date('d/m/Y'));
        $content = str_replace('[issue_date]', $formattedDate, $content);

        $signatureImage = $certificate->signature_image ?? null;
        $signatureDrawn = $certificate->signature_drawn ?? null;
        $signatureHtml  = '';

        if (!empty($signatureDrawn)) {
            $signatureHtml = '<img src="' . $signatureDrawn . '" alt="Signature Stamp" style="max-height: 110px; max-width: 280px; width: auto; height: auto; display: block; margin: 0 auto; object-fit: contain;">';
        } elseif (!empty($signatureImage)) {
            $sigPath = storage_path('app/public/signature_images/' . $signatureImage);
            $sigSrc = file_exists($sigPath)
                ? 'data:image/' . pathinfo($sigPath, PATHINFO_EXTENSION) . ';base64,' . base64_encode(file_get_contents($sigPath))
                : asset('storage/app/public/signature_images/' . $signatureImage);
            $signatureHtml = '
                <div style="text-align: center;">
                    <img src="' . $sigSrc . '" alt="Signature" style="max-height: 80px; max-width: 220px; width: auto; height: auto; display: block; margin: 0 auto 4px; object-fit: contain;">
                    <div style="width: 200px; border-top: 2px solid #000; margin: 0 auto;"></div>
                    <div style="font-size: 16px; font-weight: 700; color: #000; padding-top: 4px; font-family: Arial, sans-serif;">Signature</div>
                </div>
            ';
        } else {
            $signatureHtml = '
                <div style="text-align: center;">
                    <div style="height: 45px; font-size: 13px; color: #666; font-style: italic;">Authorized Signature</div>
                    <div style="width: 200px; border-top: 2px solid #000; margin: 0 auto;"></div>
                    <div style="font-size: 16px; font-weight: 700; color: #000; padding-top: 4px; font-family: Arial, sans-serif;">Signature</div>
                </div>
            ';
        }

        $alignedFooter = '
            <table class="certificate-footer" align="center" style="width: 660px; margin: 25px auto 10px; border-collapse: collapse; table-layout: fixed; font-family: Arial, sans-serif;">
                <colgroup>
                    <col style="width: 280px;" />
                    <col style="width: 100px;" />
                    <col style="width: 280px;" />
                </colgroup>
                <tr>
                    <td style="width: 280px; text-align: center; vertical-align: bottom; padding: 0;">' . $signatureHtml . '</td>
                    <td style="width: 100px; padding: 0;"></td>
                    <td style="width: 280px; text-align: center; vertical-align: bottom; padding: 0;">
                        <div style="font-size: 18px; font-weight: 600; color: #000; padding-bottom: 6px; font-family: Arial, sans-serif;">' . $formattedDate . '</div>
                        <div style="width: 200px; border-top: 2px solid #000; margin: 0 auto;"></div>
                        <div style="font-size: 18px; font-weight: 700; color: #000; padding-top: 6px; font-family: Arial, sans-serif;">Issued Date</div>
                    </td>
                </tr>
            </table>
        ';

        if (preg_match('/<table\s+class=["\']certificate-footer["\'][\s\S]*?<\/table>/i', $content)) {
            $content = preg_replace('/<table\s+class=["\']certificate-footer["\'][\s\S]*?<\/table>/i', $alignedFooter, $content);
        } else {
            $content = str_replace('[signature_image]', $signatureHtml, $content);
        }

        $content = str_replace('padding: 1.5% 2%;', 'padding: 10px 15px;', $content);
        $content = str_replace('padding: 15px 20px 25px;', 'padding: 10px 20px 15px;', $content);

        $pdf = App::make('dompdf.wrapper');
        $options = $pdf->getDomPDF()->getOptions();
        $options->set('isRemoteEnabled', false);
        $options->set('chroot', base_path());
        $options->set('isFontSubsettingEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf->getDomPDF()->setOptions($options);
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadHTML($content);

        $fileName = preg_replace('/[^A-Za-z0-9_\-]/', '_', ($data->course_details->course_name ?? 'Certificate') . '_' . ($data->users_data->first_name ?? 'User')) . '_Previous.pdf';

        return $pdf->download($fileName);
    }

    private function resolveTrashedCertificateData(int $assignId): array
    {
        $siteLogo = DB::table('tbl_logo_application')->latest()->first();

        $data = Asigneduser::withTrashed()
            ->with(['course_details.certificate_data.template_data', 'users_data'])
            ->where('id', $assignId)
            ->first();

        if (!$data || !$data->course_details) {
            return ['error' => 'Previous assigned course record not found.'];
        }

        $certificate = $data->course_details->certificate_data ?? null;
        $hasSignature = $certificate && (!empty($certificate->signature_drawn) || !empty($certificate->signature_image));
        if (!$hasSignature) {
            $catId = $data->course_details->category_id ?? $data->category_id;
            if (!empty($catId)) {
                $category = Category::find($catId);
                $catCert = Certificate::where(function ($q) use ($catId, $category) {
                        $q->where('category_id', $catId);
                        if ($category && !empty($category->parent_id)) {
                            $q->orWhere('category_id', $category->parent_id);
                            $q->orWhere('parent_id', $category->parent_id);
                        }
                    })
                    ->where('status', 1)
                    ->where(function ($q) {
                        $q->where(function ($sq) {
                            $sq->whereNotNull('signature_drawn')->where('signature_drawn', '!=', '');
                        })->orWhere(function ($sq) {
                            $sq->whereNotNull('signature_image')->where('signature_image', '!=', '');
                        });
                    })
                    ->latest('id')
                    ->first();

                if ($catCert) {
                    $certificate = $catCert;
                }
            }
        }

        if (!$certificate && !empty($data->course_details->category_id)) {
            $certificate = Certificate::where('category_id', $data->course_details->category_id)->first();
        }
        if (!$certificate && !empty($data->category_id)) {
            $certificate = Certificate::where('category_id', $data->category_id)->first();
        }
        if (!$certificate) {
            $certificate = Certificate::where('status', 1)->latest('id')->first();
        }

        if (!$certificate || !$certificate->template_data) {
            return ['error' => 'Certificate template not found.'];
        }

        return compact('data', 'certificate', 'siteLogo');
    }

    private function getSiteLogoSrc($siteLogo, bool $asBase64 = false): string
    {
        if ($siteLogo && !empty($siteLogo->banner_image)) {
            $logoCandidates = [
                storage_path('app/public/' . $siteLogo->banner_image),
                public_path('storage/' . $siteLogo->banner_image),
                public_path($siteLogo->banner_image),
            ];
            foreach ($logoCandidates as $cand) {
                if (file_exists($cand) && is_file($cand)) {
                    $type = pathinfo($cand, PATHINFO_EXTENSION);
                    return 'data:image/' . $type . ';base64,' . base64_encode(file_get_contents($cand));
                }
            }
        }

        $fallbackPath = public_path('images/tas-logo.png');
        if ($asBase64 && file_exists($fallbackPath)) {
            $type = pathinfo($fallbackPath, PATHINFO_EXTENSION);
            return 'data:image/' . $type . ';base64,' . base64_encode(file_get_contents($fallbackPath));
        }

        return asset('public/images/tas-logo.png');
    }
}
