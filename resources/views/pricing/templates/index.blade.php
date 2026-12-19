@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header title="Templates" subtitle="Manage purchasable templates and their prices" icon="fas fa-file-alt">
            <x-slot:actions>
                <button type="button" class="btn btn-light text-primary fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addTemplateModal">
                    <i class="fas fa-plus mr-1"></i> Add Template
                </button>
            </x-slot:actions>
        </x-page-header>

        <div class="card-box pd-20 mb-30">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th width="70">ID</th>
                            <th>String ID</th>
                            <th>Name</th>
                            <th>Amount</th>
                            <th width="110">Status</th>
                            <th width="140" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($templates as $template)
                            <tr>
                                <td>{{ $template->id }}</td>
                                <td><code>{{ $template->string_id }}</code></td>
                                <td><strong>{{ $template->name }}</strong></td>
                                <td>{{ number_format($template->amount, 2) }}</td>
                                <td>
                                    @if($template->status)
                                        <span class="badge bg-success">Active</span>
                                    @else
                                        <span class="badge bg-secondary">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-template-btn"
                                        data-id="{{ $template->id }}"
                                        data-name="{{ $template->name }}"
                                        data-amount="{{ $template->amount }}"
                                        data-status="{{ $template->status ? 1 : 0 }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-template-btn"
                                        data-id="{{ $template->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No templates found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Template Modal -->
<div class="modal fade" id="addTemplateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Template</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="addTemplateForm">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Template Name *</label>
                        <input type="text" name="name" class="form-control" required placeholder="e.g., Wedding Invitation Card">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0" name="amount" class="form-control" required placeholder="e.g., 99">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control">
                            <option value="1" selected>Active</option>
                            <option value="0">Inactive</option>
                        </select>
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

<!-- Edit Template Modal -->
<div class="modal fade" id="editTemplateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Template</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="editTemplateForm">
                @csrf
                <input type="hidden" id="editTemplateId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Template Name *</label>
                        <input type="text" name="name" id="editTemplateName" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0" name="amount" id="editTemplateAmount" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="editTemplateStatus" class="form-control">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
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

        $('#addTemplateForm').on('submit', function (e) {
            e.preventDefault();
            $.post('{{ route("templates.store") }}', $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save', 'error'));
        });

        $('.edit-template-btn').on('click', function () {
            $('#editTemplateId').val($(this).data('id'));
            $('#editTemplateName').val($(this).data('name'));
            $('#editTemplateAmount').val($(this).data('amount'));
            $('#editTemplateStatus').val($(this).data('status'));
            $('#editTemplateModal').modal('show');
        });

        $('#editTemplateForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#editTemplateId').val();
            $.post(`/templates/${id}/update`, $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update', 'error'));
        });

        $('.delete-template-btn').on('click', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this template?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/templates/${id}`,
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
