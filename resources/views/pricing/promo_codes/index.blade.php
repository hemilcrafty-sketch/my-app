@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header title="Promo Codes" subtitle="Manage discount promo codes and cart rules" icon="fas fa-tags">
            <x-slot:actions>
                <button type="button" class="btn btn-light text-primary fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addPromoModal">
                    <i class="fas fa-plus mr-1"></i> Add Promo Code
                </button>
            </x-slot:actions>
        </x-page-header>

        <div class="card-box pd-20 mb-30">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Code</th>
                            <th>Discount (%)</th>
                            <th>Extra Days</th>
                            <th>Min Cart (INR / USD)</th>
                            <th>Max Disc (INR / USD)</th>
                            <th>Expiry</th>
                            <th>Status</th>
                            <th width="130" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($promoCodes as $promo)
                            <tr>
                                <td>{{ $promo->id }}</td>
                                <td><code>{{ $promo->promo_code }}</code></td>
                                <td>{{ $promo->disc }}%</td>
                                <td>{{ $promo->additional_days }}</td>
                                <td>₹{{ $promo->min_cart_inr }} / ${{ $promo->min_cart_usd }}</td>
                                <td>₹{{ $promo->disc_upto_inr }} / ${{ $promo->disc_upto_usd }}</td>
                                <td>{{ $promo->expiry_date ?: 'No expiry' }}</td>
                                <td>
                                    @if($promo->status)
                                        <span class="badge bg-success">Active</span>
                                    @else
                                        <span class="badge bg-secondary">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-promo-btn"
                                        data-id="{{ $promo->id }}"
                                        data-code="{{ $promo->promo_code }}"
                                        data-disc="{{ $promo->disc }}"
                                        data-additional-days="{{ $promo->additional_days }}"
                                        data-expiry="{{ $promo->expiry_date }}"
                                        data-min-inr="{{ $promo->min_cart_inr }}"
                                        data-upto-inr="{{ $promo->disc_upto_inr }}"
                                        data-min-usd="{{ $promo->min_cart_usd }}"
                                        data-upto-usd="{{ $promo->disc_upto_usd }}"
                                        data-status="{{ $promo->status ? 1 : 0 }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-promo-btn"
                                        data-id="{{ $promo->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No promo codes found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Promo Modal -->
<div class="modal fade" id="addPromoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Promo Code</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="addPromoForm">
                @csrf
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Promo Code *</label>
                            <input type="text" name="promo_code" class="form-control text-uppercase" required placeholder="e.g., SAVE20">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount (%) *</label>
                            <input type="number" step="0.01" min="0" max="100" name="disc" class="form-control" required placeholder="e.g., 20">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Additional Days</label>
                            <input type="number" min="0" name="additional_days" class="form-control" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Expiry Date</label>
                            <input type="date" name="expiry_date" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Min Cart (INR)</label>
                            <input type="number" step="0.01" min="0" name="min_cart_inr" class="form-control" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount (INR)</label>
                            <input type="number" step="0.01" min="0" name="disc_upto_inr" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Min Cart (USD)</label>
                            <input type="number" step="0.01" min="0" name="min_cart_usd" class="form-control" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount (USD)</label>
                            <input type="number" step="0.01" min="0" name="disc_upto_usd" class="form-control" value="0">
                        </div>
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

<!-- Edit Promo Modal -->
<div class="modal fade" id="editPromoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Promo Code</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="editPromoForm">
                @csrf
                <input type="hidden" id="editPromoId">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Promo Code *</label>
                            <input type="text" name="promo_code" id="editPromoCode" class="form-control text-uppercase" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Discount (%) *</label>
                            <input type="number" step="0.01" min="0" max="100" name="disc" id="editPromoDisc" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Additional Days</label>
                            <input type="number" min="0" name="additional_days" id="editPromoDays" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Expiry Date</label>
                            <input type="date" name="expiry_date" id="editPromoExpiry" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Min Cart (INR)</label>
                            <input type="number" step="0.01" min="0" name="min_cart_inr" id="editPromoMinInr" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount (INR)</label>
                            <input type="number" step="0.01" min="0" name="disc_upto_inr" id="editPromoUptoInr" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Min Cart (USD)</label>
                            <input type="number" step="0.01" min="0" name="min_cart_usd" id="editPromoMinUsd" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Max Discount (USD)</label>
                            <input type="number" step="0.01" min="0" name="disc_upto_usd" id="editPromoUptoUsd" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="editPromoStatus" class="form-control">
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

        $('#addPromoForm').on('submit', function (e) {
            e.preventDefault();
            $.post('{{ route("promo_codes.store") }}', $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save', 'error'));
        });

        $('.edit-promo-btn').on('click', function () {
            $('#editPromoId').val($(this).data('id'));
            $('#editPromoCode').val($(this).data('code'));
            $('#editPromoDisc').val($(this).data('disc'));
            $('#editPromoDays').val($(this).data('additional-days'));
            $('#editPromoExpiry').val($(this).data('expiry'));
            $('#editPromoMinInr').val($(this).data('min-inr'));
            $('#editPromoUptoInr').val($(this).data('upto-inr'));
            $('#editPromoMinUsd').val($(this).data('min-usd'));
            $('#editPromoUptoUsd').val($(this).data('upto-usd'));
            $('#editPromoStatus').val($(this).data('status'));
            $('#editPromoModal').modal('show');
        });

        $('#editPromoForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#editPromoId').val();
            $.post(`/promo_codes/${id}/update`, $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update', 'error'));
        });

        $('.delete-promo-btn').on('click', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this promo code?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/promo_codes/${id}`,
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
