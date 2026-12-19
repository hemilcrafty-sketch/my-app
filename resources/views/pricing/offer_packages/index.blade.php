@include('layouts.masterhead')

<div class="main-container">
    <div class="pd-ltr-20">
        <x-page-header title="Offer Packages" subtitle="Manage offer packages with validity, gateway subscription ID, amount, and trial settings" icon="fas fa-gift">
            <x-slot:actions>
                <button type="button" class="btn btn-light text-primary fw-bold px-3" data-bs-toggle="modal" data-bs-target="#addOfferModal">
                    <i class="fas fa-plus mr-1"></i> Add Offer Package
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
                            <th>Trial Amount</th>
                            <th>Trial Days</th>
                            <th width="140" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($offerPackages as $offer)
                            <tr>
                                <td>{{ $offer->id }}</td>
                                <td><code>{{ $offer->string_id }}</code></td>
                                <td><strong>{{ $offer->plan->name ?? '-' }}</strong></td>
                                <td>{{ $offer->validity }} days</td>
                                <td>{{ $offer->gateway_sub_id ?: '-' }}</td>
                                <td>{{ number_format($offer->amount, 2) }}</td>
                                <td>{{ number_format($offer->trial_amount, 2) }}</td>
                                <td>{{ $offer->trial_days }} days</td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary edit-offer-btn"
                                        data-id="{{ $offer->id }}"
                                        data-plan-id="{{ $offer->plan_id }}"
                                        data-validity="{{ $offer->validity }}"
                                        data-gateway-sub-id="{{ $offer->gateway_sub_id }}"
                                        data-amount="{{ $offer->amount }}"
                                        data-trial-amount="{{ $offer->trial_amount }}"
                                        data-trial-days="{{ $offer->trial_days }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-offer-btn"
                                        data-id="{{ $offer->id }}">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No offer packages found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Offer Package Modal -->
<div class="modal fade" id="addOfferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Offer Package</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="addOfferForm">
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
                        <input type="number" step="0.01" min="0" name="amount" class="form-control" required placeholder="e.g., 299">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Trial Amount</label>
                            <input type="number" step="0.01" min="0" name="trial_amount" class="form-control" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Trial Days</label>
                            <input type="number" min="0" name="trial_days" class="form-control" value="0">
                        </div>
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

<!-- Edit Offer Package Modal -->
<div class="modal fade" id="editOfferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Offer Package</h5>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="editOfferForm">
                @csrf
                <input type="hidden" id="editOfferId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Plan *</label>
                        <select name="plan_id" id="editOfferPlanId" class="form-control" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Validity (Days) *</label>
                        <input type="number" name="validity" id="editOfferValidity" class="form-control" min="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gateway Sub ID</label>
                        <input type="text" name="gateway_sub_id" id="editOfferGatewaySubId" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" min="0" name="amount" id="editOfferAmount" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Trial Amount</label>
                            <input type="number" step="0.01" min="0" name="trial_amount" id="editOfferTrialAmount" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Trial Days</label>
                            <input type="number" min="0" name="trial_days" id="editOfferTrialDays" class="form-control">
                        </div>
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

        $('#addOfferForm').on('submit', function (e) {
            e.preventDefault();
            $.post('{{ route("offer_packages.store") }}', $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save', 'error'));
        });

        $('.edit-offer-btn').on('click', function () {
            $('#editOfferId').val($(this).data('id'));
            $('#editOfferPlanId').val($(this).data('plan-id'));
            $('#editOfferValidity').val($(this).data('validity'));
            $('#editOfferGatewaySubId').val($(this).data('gateway-sub-id'));
            $('#editOfferAmount').val($(this).data('amount'));
            $('#editOfferTrialAmount').val($(this).data('trial-amount'));
            $('#editOfferTrialDays').val($(this).data('trial-days'));
            $('#editOfferModal').modal('show');
        });

        $('#editOfferForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#editOfferId').val();
            $.post(`/offer_packages/${id}/update`, $(this).serialize())
                .done(res => Swal.fire('Success', res.message, 'success').then(() => location.reload()))
                .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update', 'error'));
        });

        $('.delete-offer-btn').on('click', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this offer package?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/offer_packages/${id}`,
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
