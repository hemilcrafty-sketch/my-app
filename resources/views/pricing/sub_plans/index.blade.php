@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header title="Sub Plans" subtitle="Manage subscription plans, validity, gateway subscription ID, and amount" icon="fas fa-list-alt">
            <x-slot:actions>
                <button type="button" class="btn btn-light text-primary fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addSubPlanModal">
                    <i class="fas fa-plus mr-1"></i> Add Sub Plan
                </button>
            </x-slot:actions>
        </x-page-header>

        <div class="card-box pd-20 mb-30">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>String ID</th>
                            <th>Plan</th>
                            <th>Validity (Days)</th>
                            <th>Gateway Sub ID</th>
                            <th>Amount</th>
                            <th width="140" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($subPlans as $subPlan)
                            <tr>
                                <td>{{ $subPlan->id }}</td>
                                <td><code>{{ $subPlan->string_id }}</code></td>
                                <td><strong>{{ $subPlan->plan->name ?? '-' }}</strong></td>
                                <td>{{ $subPlan->validity }} days</td>
                                <td>{{ $subPlan->gateway_sub_id ?: '-' }}</td>
                                <td>{{ number_format($subPlan->amount, 2) }}</td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-subplan-btn"
                                        data-id="{{ $subPlan->id }}"
                                        data-plan-id="{{ $subPlan->plan_id }}"
                                        data-validity="{{ $subPlan->validity }}"
                                        data-gateway-sub-id="{{ $subPlan->gateway_sub_id }}"
                                        data-amount="{{ $subPlan->amount }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-subplan-btn"
                                        data-id="{{ $subPlan->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No sub plans found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Sub Plan Modal -->
<div class="modal fade" id="addSubPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Sub Plan</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="addSubPlanForm">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Plan *</label>
                        <select name="plan_id" class="form-control" required>
                            <option value="">Select Plan</option>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Validity (Days) *</label>
                        <input type="number" name="validity" class="form-control" min="1" required placeholder="e.g., 30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gateway Sub ID</label>
                        <input type="text" name="gateway_sub_id" class="form-control" placeholder="e.g., plan_xxx or sub_xxx">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0" name="amount" class="form-control" required placeholder="e.g., 499">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Sub Plan Modal -->
<div class="modal fade" id="editSubPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Sub Plan</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="editSubPlanForm">
                @csrf
                <input type="hidden" id="editSubPlanId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Plan *</label>
                        <select name="plan_id" id="editSubPlanPlanId" class="form-control" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Validity (Days) *</label>
                        <input type="number" name="validity" id="editSubPlanValidity" class="form-control" min="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gateway Sub ID</label>
                        <input type="text" name="gateway_sub_id" id="editSubPlanGatewaySubId" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0" name="amount" id="editSubPlanAmount" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('layouts.masterscript')
<script>
    $(function () {
        const csrfToken = $('meta[name="csrf-token"]').attr('content');

        $('#addSubPlanForm').on('submit', function (e) {
            e.preventDefault();
            $.post('{{ route("sub_plans.store") }}', $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save', 'error'));
        });

        $('.edit-subplan-btn').on('click', function () {
            $('#editSubPlanId').val($(this).data('id'));
            $('#editSubPlanPlanId').val($(this).data('plan-id'));
            $('#editSubPlanValidity').val($(this).data('validity'));
            $('#editSubPlanGatewaySubId').val($(this).data('gateway-sub-id'));
            $('#editSubPlanAmount').val($(this).data('amount'));
            $('#editSubPlanModal').modal('show');
        });

        $('#editSubPlanForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#editSubPlanId').val();
            $.post(`/sub_plans/${id}/update`, $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update', 'error'));
        });

        $('.delete-subplan-btn').on('click', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this sub plan?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/sub_plans/${id}`,
                    type: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                }).done(res => Swal.fire('Deleted', res.message, 'success').then(() => location.reload()))
                  .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to delete', 'error'));
            });
        });
    });
</script>
</body>
</html>
