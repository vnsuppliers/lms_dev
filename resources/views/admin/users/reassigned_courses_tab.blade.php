<style>
    .reassigned-no-shadow,
    .reassigned-no-shadow:hover,
    .reassigned-no-shadow:focus,
    .reassigned-no-shadow:active {
        box-shadow: none !important;
        outline: none !important;
    }
    .reassigned-accordion-btn[aria-expanded="true"] {
        background-color: #005452 !important;
        border-color: #005452 !important;
        color: #ffffff !important;
    }
    .reassigned-accordion-btn[aria-expanded="true"] i {
        transform: rotate(180deg);
        transition: transform 0.2s ease;
    }
    .reassigned-courses-table tbody tr:hover > td {
        background-color: transparent !important;
        --bs-table-accent-bg: transparent !important;
    }
</style>

<div class="col-12 px-0">
    @if($reassignedHistory->isEmpty())
        <div class="text-center py-5 bg-white">
            <img src="{{ asset('public/images/no-cer-found-image.jpg') }}" class="img-fluid mx-auto d-block mb-2" style="max-width: 130px;" alt="No Data">
            <div class="text-muted fw-semibold">No reassigned courses found for this user.</div>
        </div>
    @else
        <div class="table-responsive" id="reassignedCoursesAccordion">
            <table class="table reassigned-courses-table mb-0" style="width: 100%;">
                <tbody>
                    @foreach($reassignedHistory as $item)
                        @php
                            $trashed = $item->trashed_assign;
                            $current = $item->current_assign;
                            $course  = $item->course;
                            $collapseId = 'reassignedCourse_' . $trashed->id;
                            $prevAssignedDate = $trashed->created_at ? \Carbon\Carbon::parse($trashed->created_at)->format('M d, Y') : '—';
                            $reassignedDate   = ($current && $current->created_at)
                                ? \Carbon\Carbon::parse($current->created_at)->format('M d, Y')
                                : ($trashed->deleted_at ? \Carbon\Carbon::parse($trashed->deleted_at)->format('M d, Y') : '—');
                            $totalPrevAttempts = $item->assessment_attempt_count + $item->exam_attempt_count;
                        @endphp
                        <tr>
                            <td class="fw-bold align-middle" style="padding: 14px 18px; font-size: 14px; color: #212529 !important;">
                                <div>
                                    <i class="fa-solid fa-graduation-cap text-primary me-2"></i>{{ $course->course_name ?? 'N/A' }}
                                </div>
                                <div class="fw-normal text-muted mt-1" style="font-size: 12px; padding-left: 24px;">
                                    Prev Assigned: {{ $prevAssignedDate }} &bull; Reassigned: {{ $reassignedDate }}
                                </div>
                            </td>
                            <td class="align-middle" style="padding: 10px 18px;">
                                <div class="d-flex align-items-center justify-content-end gap-2 flex-wrap">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary reassigned-no-shadow reassigned-accordion-btn px-3 py-1"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#{{ $collapseId }}"
                                            aria-expanded="false"
                                            aria-controls="{{ $collapseId }}"
                                            title="View Previous Attempts">
                                        <i class="fa-solid fa-chevron-down"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr class="collapse-row">
                            <td colspan="2" class="p-0 border-0">
                                <div class="collapse" id="{{ $collapseId }}" data-bs-parent="#reassignedCoursesAccordion">
                                    <div class="p-4 border-bottom" style="background-color: #f8fafc;">
                                        @if($item->assessment_items->isEmpty() && $item->exam_items->isEmpty())
                                            <div class="card border rounded-3 mb-0 bg-white p-3 text-center text-muted">
                                                No previous assessment or assignment attempts recorded for this assignment.
                                            </div>
                                        @else
                                            <div class="card border rounded-3 mb-0 bg-white overflow-hidden">
                                                <div class="table-responsive">
                                                    <table class="table table-bordered align-middle mb-0" style="table-layout: fixed; width: 100%;">
                                                        <colgroup>
                                                            <col style="width: 11%;">
                                                            <col style="width: 23%;">
                                                            <col style="width: 11%;">
                                                            <col style="width: 11%;">
                                                            <col style="width: 10%;">
                                                            <col style="width: 34%;">
                                                        </colgroup>
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th style="text-align: center; font-weight: 600; padding: 10px 12px; font-size: 13px;">Type</th>
                                                                <th style="font-weight: 600; padding: 10px 14px; font-size: 13px;">Name</th>
                                                                <th style="text-align: center; font-weight: 600; padding: 10px 12px; font-size: 13px;">Attempts</th>
                                                                <th style="text-align: center; font-weight: 600; padding: 10px 12px; font-size: 13px;">Score</th>
                                                                <th style="text-align: center; font-weight: 600; padding: 10px 12px; font-size: 13px;">Status</th>
                                                                <th style="text-align: center; font-weight: 600; padding: 10px 12px; font-size: 13px;">Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($item->assessment_items as $ass)
                                                                <tr>
                                                                    @if($loop->first)
                                                                        <td class="text-center align-middle" rowspan="{{ $item->assessment_items->count() }}" style="background-color: #f8fafc;">
                                                                            <span class="badge bg-light text-primary border" style="font-size: 11px; font-weight: 600;">Assessment</span>
                                                                        </td>
                                                                    @endif
                                                                    <td style="padding: 10px 14px;">
                                                                        <div class="fw-semibold text-dark" style="font-size: 13px;">{{ $ass['name'] }}</div>
                                                                        @if($ass['completed_at'])
                                                                            <div class="text-muted" style="font-size: 11.5px;">
                                                                                {{ \Carbon\Carbon::parse($ass['completed_at'])->format('M d, Y h:i A') }}
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <span class="badge bg-light text-dark border" style="font-size: 11.5px; font-weight: 600;">
                                                                            {{ $ass['attempt_count'] }} {{ $ass['attempt_count'] === 1 ? 'Attempt' : 'Attempts' }}
                                                                        </span>
                                                                    </td>
                                                                    <td class="text-center">{!! $ass['score_html'] !!}</td>
                                                                    <td class="text-center">
                                                                        @if($ass['passed'])
                                                                            <span class="badge bg-success px-3 py-1" style="font-size: 11.5px;">Passed</span>
                                                                        @else
                                                                            <span class="badge bg-danger px-3 py-1" style="font-size: 11.5px;">{{ $ass['status'] }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <div class="d-inline-flex align-items-center justify-content-center gap-1 flex-nowrap">
                                                                            @if(!empty($ass['result_url']))
                                                                                <a href="javascript:;"
                                                                                   data-user-id="{{ $trashed->user_id }}"
                                                                                   data-assign-id="{{ $trashed->id }}"
                                                                                   data-link="{{ $ass['result_url'] }}"
                                                                                   class="btn btn-sm btn-outline-primary reassigned-no-shadow text-nowrap px-2 py-1 take_reassigned_result"
                                                                                   style="font-size: 11px; border-radius: 4px;">
                                                                                    <i class="fa-solid fa-eye me-1"></i>Result
                                                                                </a>
                                                                            @endif
                                                                            @if($ass['passed'])
                                                                                <button type="button"
                                                                                        class="btn btn-sm btn-outline-primary reassigned-no-shadow view-reassigned-cert-btn text-nowrap px-2 py-1"
                                                                                        style="font-size: 11px; border-radius: 4px;"
                                                                                        data-assign-id="{{ $ass['assign_id'] ?? $trashed->id }}"
                                                                                        data-course-name="{{ $ass['name'] }}">
                                                                                    <i class="fa-solid fa-award me-1"></i>Certificate
                                                                                </button>
                                                                                <a href="{{ url('admin/reassigned-certificate/download/' . ($ass['assign_id'] ?? $trashed->id)) }}"
                                                                                   class="btn btn-sm btn-outline-primary reassigned-no-shadow text-nowrap px-2 py-1"
                                                                                   style="font-size: 11px; border-radius: 4px;"
                                                                                   target="_blank">
                                                                                    <i class="fa-solid fa-download me-1"></i>Download
                                                                                </a>
                                                                            @endif
                                                                            @if(empty($ass['result_url']) && !$ass['passed'])
                                                                                <span class="text-muted small">-</span>
                                                                            @endif
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            @foreach($item->exam_items as $ex)
                                                                <tr @if($loop->first && $item->assessment_items->isNotEmpty()) style="border-top: 2px solid #cbd5e1;" @endif>
                                                                    @if($loop->first)
                                                                        <td class="text-center align-middle" rowspan="{{ $item->exam_items->count() }}" style="background-color: #f8fafc;">
                                                                            <span class="badge bg-light text-secondary border" style="font-size: 11px; font-weight: 600;">Assignment</span>
                                                                        </td>
                                                                    @endif
                                                                    <td style="padding: 10px 14px;">
                                                                        <div class="fw-semibold text-dark" style="font-size: 13px;">{{ $ex['name'] }}</div>
                                                                        @if($ex['completed_at'])
                                                                            <div class="text-muted" style="font-size: 11.5px;">
                                                                                {{ \Carbon\Carbon::parse($ex['completed_at'])->format('M d, Y h:i A') }}
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <span class="badge bg-light text-dark border" style="font-size: 11.5px; font-weight: 600;">
                                                                            {{ $ex['attempt_count'] }} {{ $ex['attempt_count'] === 1 ? 'Attempt' : 'Attempts' }}
                                                                        </span>
                                                                    </td>
                                                                    <td class="text-center"><span class="text-muted small">-</span></td>
                                                                    <td class="text-center">
                                                                        @if($ex['passed'])
                                                                            <span class="badge bg-success px-3 py-1" style="font-size: 11.5px;">Passed</span>
                                                                        @elseif(strtolower($ex['status']) === 'pending')
                                                                            <span class="badge bg-warning text-dark px-3 py-1" style="font-size: 11.5px;">Pending</span>
                                                                        @else
                                                                            <span class="badge bg-danger px-3 py-1" style="font-size: 11.5px;">{{ $ex['status'] }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        @if($ex['passed'])
                                                                            <div class="d-inline-flex align-items-center justify-content-center gap-1 flex-nowrap">
                                                                                <button type="button"
                                                                                        class="btn btn-sm btn-outline-primary reassigned-no-shadow view-reassigned-cert-btn text-nowrap px-2 py-1"
                                                                                        style="font-size: 11px; border-radius: 4px;"
                                                                                        data-assign-id="{{ $ex['assign_id'] ?? $trashed->id }}"
                                                                                        data-course-name="{{ $ex['name'] }}">
                                                                                    <i class="fa-solid fa-award me-1"></i>Certificate
                                                                                </button>
                                                                                <a href="{{ url('admin/reassigned-certificate/download/' . ($ex['assign_id'] ?? $trashed->id)) }}"
                                                                                   class="btn btn-sm btn-outline-primary reassigned-no-shadow text-nowrap px-2 py-1"
                                                                                   style="font-size: 11px; border-radius: 4px;"
                                                                                   target="_blank">
                                                                                    <i class="fa-solid fa-download me-1"></i>Download
                                                                                </a>
                                                                            </div>
                                                                        @else
                                                                            <span class="text-muted small">-</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<script>
    $(document).off('show.bs.collapse.reassignedAccordion').on('show.bs.collapse.reassignedAccordion', '#reassignedCoursesAccordion .collapse', function () {
        var $current = $(this);
        $('#reassignedCoursesAccordion .collapse.show').not($current).each(function () {
            if (typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
                var instance = bootstrap.Collapse.getInstance(this);
                if (instance) {
                    instance.hide();
                } else {
                    $(this).collapse('hide');
                }
            } else {
                $(this).removeClass('show');
            }
            var id = $(this).attr('id');
            $('button[data-bs-target="#' + id + '"]').attr('aria-expanded', 'false');
        });
    });
</script>
