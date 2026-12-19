@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header title="Plans" subtitle="Manage base subscription plans" icon="fas fa-layer-group">
            <x-slot:actions>
                <button type="button" class="btn btn-light text-primary fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addPlanModal">
                    <i class="fas fa-plus mr-1"></i> Add Plan
                </button>
            </x-slot:actions>
        </x-page-header>

        <div class="card-box pd-20 mb-30">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th width="80">ID</th>
                            <th>Name</th>
                            <th width="180">Created At</th>
                            <th width="160" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($plans as $plan)
                            <tr>
                                <td>{{ $plan->id }}</td>
                                <td><strong>{{ $plan->name }}</strong></td>
                                <td>{{ $plan->created_at?->format('Y-m-d H:i') }}</td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-plan-btn"
                                        data-id="{{ $plan->id }}" data-name="{{ $plan->name }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-plan-btn"
                                        data-id="{{ $plan->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">No plans found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Plan Modal -->
<div class="modal fade" id="addPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Plan</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="addPlanForm">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Plan Name *</label>
                        <input type="text" name="name" class="form-control" required placeholder="e.g., Pro Plan">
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

<!-- Edit Plan Modal -->
<div class="modal fade" id="editPlanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Plan</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="editPlanForm">
                @csrf
                <input type="hidden" id="editPlanId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Plan Name *</label>
                        <input type="text" name="name" id="editPlanName" class="form-control" required>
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

        $('#addPlanForm').on('submit', function (e) {
            e.preventDefault();
            $.post('{{ route("plans.store") }}', $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save', 'error'));
        });

        $('.edit-plan-btn').on('click', function () {
            $('#editPlanId').val($(this).data('id'));
            $('#editPlanName').val($(this).data('name'));
            $('#editPlanModal').modal('show');
        });

        $('#editPlanForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#editPlanId').val();
            $.post(`/plans/${id}/update`, $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update', 'error'));
        });

        $('.delete-plan-btn').on('click', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this plan?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/plans/${id}`,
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
