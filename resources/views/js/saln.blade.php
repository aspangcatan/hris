<script>
    const children_modal = new bootstrap.Modal(document.getElementById('children_modal'));
    const real_properties_modal = new bootstrap.Modal(document.getElementById('real_properties_modal'));
    const spouse_real_properties_modal = new bootstrap.Modal(document.getElementById('spouse_real_properties_modal'));
    const personal_properties_modal = new bootstrap.Modal(document.getElementById('personal_properties_modal'));
    const spouse_personal_properties_modal = new bootstrap.Modal(document.getElementById('spouse_personal_properties_modal'));
    const liabilities_modal = new bootstrap.Modal(document.getElementById('liabilities_modal'));
    const spouse_liabilities_modal = new bootstrap.Modal(document.getElementById('spouse_liabilities_modal'));
    const business_interest_modal = new bootstrap.Modal(document.getElementById('business_interest_modal'));
    const spouse_business_interest_modal = new bootstrap.Modal(document.getElementById('spouse_business_interest_modal'));
    const government_relative_modal = new bootstrap.Modal(document.getElementById('government_relative_modal'));
    const marriages_modal = new bootstrap.Modal(document.getElementById('marriages_modal'));
    const saln_modal = new bootstrap.Modal(document.getElementById('saln_modal'));
    const saln_form_modal = new bootstrap.Modal(document.getElementById('saln_form_modal'));

    let currentEditingYear = null;

    // saln_declarant.id of the SALN open in the form - every item is saved and
    // loaded by this id (the as-of date is just a field of the SALN).
    let currentSalnId = null;
    let currentSalnIsNew = false;   // created by "Create New SALN" in this session
    let currentSalnSaved = false;   // Save & Finalize succeeded

    let children_id = 0;
    let marriages_id = 0;
    let government_relative_id = 0;

    let real_properties_id = 0;
    let spouse_real_properties_id = 0;

    let personal_properties_id = 0;
    let spouse_personal_properties_id = 0;

    let liabilities_id = 0;
    let spouse_liabilities_id = 0;

    let business_interest_id = 0;
    let spouse_business_interest_id = 0;

    function getComplianceDate() {
        const as_of_month = $("#as_of_month").val();
        const as_of_day = $("#as_of_day").val();
        const as_of_year = $("#as_of_year").val();
        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'];
        const monthIndex = monthNames.indexOf(as_of_month) + 1;
        if (monthIndex === 0) return as_of_year + '-12-31';
        return as_of_year + '-' + String(monthIndex).padStart(2, '0') + '-' + String(as_of_day).padStart(2, '0');
    }

    function getComplianceYear() {
        return $("#as_of_year").val();
    }

    const SALN_COMPLIANCE_HINTS = {
        'Assumption of office': 'Filed within 30 days after you start in government service.',
        'Annual Filing': 'Filed every year, on or before April 30.',
        'Exit': 'Filed within 30 days after you leave government service.'
    };
    const SALN_FILING_HINTS = {
        'Joint Filing': 'You and your spouse are both in government and file one SALN together.',
        'Separate Filing': 'You and your spouse are both in government and each files their own SALN.',
        'Not Applicable': 'You are not married, or your spouse is not in government service.'
    };

    function updateFooterStatusDisplay() {
        const type = $('input[name="compliance_for"]:checked').val() || 'Annual Filing';
        const filing = $('input[name="filing_type"]:checked').val() || 'Not Applicable';
        const asOf = $("#as_of_month").val() + ' ' + $("#as_of_day").val() + ', ' + $("#as_of_year").val();
        $("#footer_filing_mode_display").text(`${type} · ${filing} · as of ${asOf}`);
        $("#sf_compliance_hint").text(SALN_COMPLIANCE_HINTS[type] || '');
        $("#sf_filing_hint").text(SALN_FILING_HINTS[filing] || '');
    }


    $(document).ready(function () {

        // ==================== SALN HISTORICAL LIST ====================

        // Load SALN records on page load
        loadSalnRecords();

        // Year filter change
        $("#filter_compliance_year").change(function () {
            loadSalnRecords();
        });

        // Closing a SALN that was created here but never saved: keep it or discard it
        $('#saln_form_modal').on('hidden.bs.modal', function (e) {
            if (e.target !== this) return;
            const salnId = currentSalnId;
            const unsavedNew = currentSalnIsNew && !currentSalnSaved;
            currentSalnId = null;
            currentSalnIsNew = false;
            currentSalnSaved = false;
            if (!unsavedNew || !salnId) {
                loadSalnRecords();
                return;
            }
            Swal.fire({
                title: 'Keep this new SALN?',
                text: 'You closed the form without saving. Keep it as a draft in your list, or discard it and everything you added to it?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Keep draft',
                cancelButtonText: 'Discard',
                confirmButtonColor: 'var(--primary)',
                cancelButtonColor: '#d33',
                reverseButtons: true,
                allowOutsideClick: false
            }).then(result => {
                if (result.isConfirmed) {
                    loadSalnRecords();
                    return;
                }
                deleteSalnRequest(salnId).finally(loadSalnRecords);
            });
        });

        // Open Create New SALN modal
        $("#btn_open_create_saln").click(function () {
            currentEditingYear = null;
            $("#salnFormModalLabel").text('Create new SALN');
            // Reset form fields for new entry
            $("input[name='compliance_for'][value='Annual Filing']").prop('checked', true);
            $("input[name='filing_type'][value='Not Applicable']").prop('checked', true);
            $("#as_of_year").val(new Date().getFullYear());
            $("#as_of_month").val('December');
            $("#as_of_day").val('31');

            const targetDate = getComplianceDate();
            const year = getComplianceYear();

            // Auto-populate from latest SALN
            const btn = $(this);
            const originalText = btn.html();
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Populating...');

            fetch('{{ route('cloneLatestSaln') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({ target_date: targetDate })
            })
            .then(res => res.json())
            .then(data => {
                btn.prop('disabled', false).html(originalText);
                if (data.code != 200 || !data.saln_id) {
                    toastr.error(data.message || 'Could not start a new SALN', 'Error');
                    return;
                }

                // The new SALN's id - every item added in the form is saved under it
                currentSalnId = data.saln_id;
                currentSalnIsNew = true;
                currentSalnSaved = false;

                if (data.cloned_from) {
                    toastr.info(data.message, "Pre-filled");

                    // Manually populate Declarant info
                    if (data.declarant) {
                        $("#declarant_position").val(data.declarant.position);
                        $("#declarant_agency").val(data.declarant.agency);
                        $("#declarant_address").val(data.declarant.office);
                        $("#declarant_issued_id").val(data.declarant.government_id_issued);
                        $("#declarant_id_no").val(data.declarant.government_id_no);
                        $("#declarant_date_issued").val(data.declarant.date_issued);
                    }
                    
                    // Manually populate Spouse info
                    if (data.spouse) {
                        $("#spouse_position").val(data.spouse.position);
                        $("#spouse_agency").val(data.spouse.agency);
                        $("#spouse_address").val(data.spouse.office);
                        $("#spouse_issued_id").val(data.spouse.government_id_issued);
                        $("#spouse_id_no").val(data.spouse.government_id_no);
                        $("#spouse_date_issued").val(data.spouse.date_issued);
                    }

                    if (data.family_background) {
                        $("#spouse_fname").val(data.family_background.spouse_fname);
                        $("#spouse_mname").val(data.family_background.spouse_mname);
                        $("#spouse_lname").val(data.family_background.spouse_lname);
                    }
                }
                
                saln_form_modal.show();
                $("#saln_loader_overlay").show();
                
                // Reload section lists (cloned sub-items); skip declarant/spouse
                // when they were pre-filled from the previous SALN
                reloadAllSalnSections(null, !!data.declarant).finally(() => {
                    $("#saln_loader_overlay").hide();
                });
            })
            .catch(err => {
                console.log(err);
                btn.prop('disabled', false).html(originalText);
                toastr.error('Could not start a new SALN', 'Error');
            });
        });




        // ==================== END SALN HISTORICAL LIST ====================

        $("#btn_print_saln").click(function () {
            $("#print_date").val(moment().format("YYYY-MM-DD"));
            saln_modal.toggle();
        });

        $("#btn_reset_saln_rows").click(function () {
            $(".saln-row-setting").each(function () {
                $(this).val($(this).data("default")).removeClass("is-invalid");
            });
        });

        $("#btn_confirm_print").click(function () {
            const filing_type = $("input[name='filing_type']:checked").val();
            const compliance_type = $("input[name='compliance_for']:checked").val();
            const compliance_for = getComplianceDate();

            const spouse_signature = $("#spouse_signature").val();
            const as_of_month = $("#as_of_month").val();
            const as_of_day = $("#as_of_day").val();
            const as_of_year = $("#as_of_year").val();

            if (filing_type === undefined) {
                alert("Please specify Filing type");
                return;
            }

            const business_interest_checkbox = ($("#business_interest_checkbox").is(":checked")) ? 1 : 0;
            const government_relatives_checkbox = ($("#government_relatives_checkbox").is(":checked")) ? 1 : 0;

            const date = $("#print_date").val();
            const sworn_date = $("#saln_sworn_date").val();

            if (date == "") {
                alert("Please fill in date");
                return;
            }

            if (sworn_date == "") {
                alert("Please fill in sworn date");
                return;
            }

            // Rows per table on the main form (N/A fills the empty ones)
            let rowParams = '';
            let rowsValid = true;
            $(".saln-row-setting").each(function () {
                const n = parseInt($(this).val(), 10);
                const ok = Number.isInteger(n) && n >= 1 && n <= 30;
                $(this).toggleClass("is-invalid", !ok);
                if (!ok) rowsValid = false;
                rowParams += '&' + this.id + '=' + n;
            });
            if (!rowsValid) {
                alert("Rows per table must be a whole number from 1 to 30");
                return;
            }

            const before_me = moment(sworn_date).format("Do");
            const day_of = moment(sworn_date).format("MMMM") + " " + moment(sworn_date).format("YYYY");

            window.open(
                '{{ route('printSaln') }}?id=0&print_date=' + date + '&filing_type=' + filing_type +
                '&saln_id=' + currentSalnId +
                '&compliance_for=' + compliance_for +
                '&compliance_type=' + encodeURIComponent(compliance_type) +
                '&business_interest=' + business_interest_checkbox +
                '&government_relatives=' + government_relatives_checkbox +
                '&as_of_month=' + as_of_month +
                '&as_of_day=' + as_of_day +
                '&as_of_year=' + as_of_year +
                '&before_me=' + before_me +
                '&spouse_signature=' + spouse_signature +
                '&day_of=' + day_of +
                rowParams,
                '_blank' // <- This is what makes it open in a new window.
            );
        });

        // Add-button handlers registered by SALN inline engine (see bottom of this script)


        $("#btn_save_business_interest").click(function () {
            const business_enterprise = $("#business_enterprise").val().trim().toUpperCase();
            const business_address = $("#business_address").val().trim().toUpperCase();
            const nature = $("#business_nature").val().trim().toUpperCase();
            const date_acquisition = $("#business_date_acquisition").val().trim().toUpperCase();

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: business_interest_id,
                enterprise: business_enterprise,
                address: business_address,
                nature: nature,
                date_acquisition: date_acquisition
            }

            fetch('{{ route('insertBusinessInterest') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    business_interest_modal.toggle();
                    toastr.success(data.message, "Information");
                    getBusinessInterest();
                }).catch(err => {
                console.log(err);
                toastr.error(err, 'Something went wrong');
            });
        });

        $("#btn_save_spouse_business_interest").click(function () {
            const business_enterprise = $("#spouse_business_enterprise").val().trim().toUpperCase();
            const business_address = $("#spouse_business_address").val().trim().toUpperCase();
            const nature = $("#spouse_business_nature").val().trim().toUpperCase();
            const date_acquisition = $("#spouse_business_date_acquisition").val().trim().toUpperCase();

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: spouse_business_interest_id,
                enterprise: business_enterprise,
                address: business_address,
                nature: nature,
                date_acquisition: date_acquisition
            }

            fetch('{{ route('insertSpouseBusinessInterest') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    spouse_business_interest_modal.toggle();
                    toastr.success(data.message, "Information");
                    getSpouseBusinessInterest();
                }).catch(err => {
                console.log(err);
                toastr.error(err, 'Something went wrong');
            });
        });

        $("#btn_save_children").click(function () {
            const name = $("#children_name").val().toUpperCase().trim();
            const birthdate = $("#children_birthdate").val();

            if (name == "") {
                alert("Name is required");
                return;
            }
            if (birthdate == "") {
                alert("Birthdate is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: children_id,
                name: name,
                birthdate: birthdate
            }

            fetch('{{ route('insertSalnChildren') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    children_modal.toggle();
                    toastr.success(data.message, "Information");
                    getChildren();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_real").click(function () {
            const description = $("#real_description").val().toUpperCase().trim();
            const kind = $("#real_kind").val().toUpperCase().trim();
            const exact_location = $("#real_location").val().toUpperCase().trim();
            const assessed_value = $('#real_assessed_value').val().toUpperCase().trim();
            const current_fair = $("#real_current_fair").val().toUpperCase().trim();
            const acquisition_year = $("#real_acquisition_year").val().toUpperCase().trim();
            const acquisition_mode = $("#real_acquisition_mode").val().toUpperCase().trim();
            const acquisition_cost = $("#real_acquisition_cost").val().toUpperCase().trim();

            if (description == "") {
                alert("Description is required");
                return;
            }

            if (kind == "") {
                alert("Kind is required");
                return;
            }

            if (exact_location == "") {
                alert("Exact location is required");
                return;
            }

            if (assessed_value == "") {
                alert("Assessed value is required");
                return;
            }

            if (current_fair == "") {
                alert("Current fair is required");
                return;
            }

            if (acquisition_year == "") {
                alert("Acquisition year is required");
                return;
            }

            if (acquisition_mode == "") {
                alert("Acquisition mode is required");
                return;
            }

            if (acquisition_cost == "") {
                alert("Acquisition cost is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: real_properties_id,
                description: description,
                kind: kind,
                exact_location: exact_location,
                assessed_value: assessed_value,
                current_fair: current_fair,
                acquisition_year: acquisition_year,
                acquisition_mode: acquisition_mode,
                acquisition_cost: acquisition_cost
            }

            fetch('{{ route('insertRealProperties') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    real_properties_modal.toggle();
                    toastr.success(data.message, "Information");
                    getRealProperties();
                }).catch(err => {
                console.log(err);
            })

        });

        $("#btn_save_spouse_real").click(function () {
            const description = $("#spouse_real_description").val().toUpperCase().trim();
            const kind = $("#spouse_real_kind").val().toUpperCase().trim();
            const exact_location = $("#spouse_real_location").val().toUpperCase().trim();
            const assessed_value = $('#spouse_real_assessed_value').val().toUpperCase().trim();
            const current_fair = $("#spouse_real_current_fair").val().toUpperCase().trim();
            const acquisition_year = $("#spouse_real_acquisition_year").val().toUpperCase().trim();
            const acquisition_mode = $("#spouse_real_acquisition_mode").val().toUpperCase().trim();
            const acquisition_cost = $("#spouse_real_acquisition_cost").val().toUpperCase().trim();

            if (description == "") {
                alert("Description is required");
                return;
            }

            if (kind == "") {
                alert("Kind is required");
                return;
            }

            if (exact_location == "") {
                alert("Exact location is required");
                return;
            }

            if (assessed_value == "") {
                alert("Assessed value is required");
                return;
            }

            if (current_fair == "") {
                alert("Current fair is required");
                return;
            }

            if (acquisition_year == "") {
                alert("Acquisition year is required");
                return;
            }

            if (acquisition_mode == "") {
                alert("Acquisition mode is required");
                return;
            }

            if (acquisition_cost == "") {
                alert("Acquisition cost is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: spouse_real_properties_id,
                description: description,
                kind: kind,
                exact_location: exact_location,
                assessed_value: assessed_value,
                current_fair: current_fair,
                acquisition_year: acquisition_year,
                acquisition_mode: acquisition_mode,
                acquisition_cost: acquisition_cost
            }

            fetch('{{ route('insertSpouseRealProperties') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    spouse_real_properties_modal.toggle();
                    toastr.success(data.message, "Information");
                    getSpouseRealProperties();
                }).catch(err => {
                console.log(err);
            })

        });

        $("#btn_save_personal").click(function () {
            const gadget = $("#personal_gadget").val().trim().toUpperCase();
            const various_years = $("#personal_various_years").val().trim().toUpperCase();
            const acquisition_cost = $("#personal_acquisition_cost").val();

            if (gadget == "") {
                alert("Gadget/Appliances is required");
                return;
            }

            if (various_years == "") {
                alert("Various years is required");
                return;
            }

            if (acquisition_cost == "") {
                alert("Acquisition cost is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: personal_properties_id,
                gadget: gadget,
                various_years: various_years,
                acquisition_cost: acquisition_cost
            }

            fetch('{{ route('insertPersonalProperties') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    personal_properties_modal.toggle();
                    toastr.success(data.message, "Information");
                    getPersonalProperties();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_spouse_personal").click(function () {
            const gadget = $("#spouse_personal_gadget").val().trim().toUpperCase();
            const various_years = $("#spouse_personal_various_years").val().trim().toUpperCase();
            const acquisition_cost = $("#spouse_personal_acquisition_cost").val();

            if (gadget == "") {
                alert("Gadget/Appliances is required");
                return;
            }

            if (various_years == "") {
                alert("Various years is required");
                return;
            }

            if (acquisition_cost == "") {
                alert("Acquisition cost is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: spouse_personal_properties_id,
                gadget: gadget,
                various_years: various_years,
                acquisition_cost: acquisition_cost
            }

            fetch('{{ route('insertSpousePersonalProperties') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    spouse_personal_properties_modal.toggle();
                    toastr.success(data.message, "Information");
                    getSpousePersonalProperties();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_liabilities").click(function () {
            const nature = $("#liabilities_nature").val().trim().toUpperCase();
            const creditors_name = $("#liabilities_creditors_name").val().trim().toUpperCase();
            const outstanding_balance = $("#liabilities_outstanding_balance").val();

            if (nature == "") {
                alert("Nature is required");
                return;
            }

            if (creditors_name == "") {
                alert("Creditors name is required");
                return;
            }

            if (outstanding_balance == "") {
                alert("Outstanding balance is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: liabilities_id,
                nature: nature,
                creditors_name: creditors_name,
                outstanding_balance: outstanding_balance
            }

            fetch('{{ route('insertLiabilities') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    liabilities_modal.toggle();
                    toastr.success(data.message, "Information");
                    getLiabilities();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_spouse_liabilities").click(function () {
            const nature = $("#spouse_liabilities_nature").val().trim().toUpperCase();
            const creditors_name = $("#spouse_liabilities_creditors_name").val().trim().toUpperCase();
            const outstanding_balance = $("#spouse_liabilities_outstanding_balance").val();

            if (nature == "") {
                alert("Nature is required");
                return;
            }

            if (creditors_name == "") {
                alert("Creditors name is required");
                return;
            }

            if (outstanding_balance == "") {
                alert("Outstanding balance is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: spouse_liabilities_id,
                nature: nature,
                creditors_name: creditors_name,
                outstanding_balance: outstanding_balance
            }

            fetch('{{ route('insertSpouseLiabilities') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    spouse_liabilities_modal.toggle();
                    toastr.success(data.message, "Information");
                    getSpouseLiabilities();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_government_relative").click(function () {
            const name = $("#relative_name").val().trim().toUpperCase();
            const relationship = $("#relative_relationship").val().trim().toUpperCase();
            const position = $("#relative_position").val().trim().toUpperCase();
            const agency = $("#relative_agency").val().trim().toUpperCase();

            if (name == "") {
                alert("Relative name is required");
                return;
            }

            if (relationship == "") {
                alert("Relationship is required");
                return;
            }


            if (position == "") {
                alert("Position is required");
                return;
            }

            if (agency == "") {
                alert("Agency is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: government_relative_id,
                name: name,
                relationship: relationship,
                position: position,
                agency: agency
            }

            fetch('{{ route('insertGovernmentRelative') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    government_relative_modal.toggle();
                    toastr.success(data.message, "Information");
                    getGovernmentRelative();
                }).catch(err => {
                console.log(err);
            });
        });

        $("#btn_save_marriage").click(function () {
            const spouse_name = $("#spouse_name").val().trim().toUpperCase();

            if (spouse_name == "") {
                alert("Name is required");
                return;
            }

            const params = {
                saln_id: currentSalnId,
                compliance_for: getComplianceDate(),
                id: marriages_id,
                spouse: spouse_name,
            }

            fetch('{{ route('insertMarriages') }}', {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify(params)
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    marriages_modal.toggle();
                    toastr.success(data.message, "Information");
                    getMarriages();
                }).catch(err => {
                console.log(err);
            });
        });

        const year = getComplianceYear();
        reloadAllSalnSections(year);

        // Footer status + option hints follow the statement details
        $('input[name="compliance_for"], input[name="filing_type"], #as_of_month, #as_of_day, #as_of_year').on('change', function() {
            updateFooterStatusDisplay();
        });

        // Values are also set programmatically (create / edit), which fires no change event
        $('#saln_form_modal').on('shown.bs.modal', updateFooterStatusDisplay);

        // Always start on Declarant > Profile & ID
        $('#saln_form_modal').on('show.bs.modal', function (e) {
            if (e.target !== this) return;
            ['tab_declarant_board', 'tab_personal-info', 'tab_spouse_personal-info'].forEach(id =>
                bootstrap.Tab.getOrCreateInstance(document.getElementById(id)).show());
            $('#saln_form_body').scrollTop(0);
        });

        // "Next: ..." buttons at the bottom of each section
        $('#saln_form_modal').on('click', '.sf-next', function () {
            bootstrap.Tab.getOrCreateInstance(document.getElementById($(this).data('sf-board'))).show();
            bootstrap.Tab.getOrCreateInstance(document.getElementById($(this).data('sf-pane'))).show();
            $('#saln_form_body').scrollTop(0);
        });

        // Item counts on the section tabs
        $('#saln_form_modal [data-sf-count]').each(function () {
            const badge = this;
            const tbody = document.querySelector(badge.dataset.sfCount);
            if (!tbody) return;
            const refresh = () => {
                // Skip the unsaved new row and the global "No records found" placeholder row
                const n = tbody.querySelectorAll(':scope > tr:not(.saln-inline-row[data-id="0"]):not(.empty-record-row)').length;
                badge.textContent = n > 0 ? n : '';
            };
            new MutationObserver(refresh).observe(tbody, { childList: true });
            refresh();
        });

        // Initial call
        updateFooterStatusDisplay();

        // Finalize SALN Logic
        $("#btn_save_and_finalize").click(function() {
            const complianceDate = getComplianceDate();
            const complianceType = $('input[name="compliance_for"]:checked').val();
            const filingType = $('input[name="filing_type"]:checked').val();

            Swal.fire({
                title: 'Save SALN Declaration?',
                html: `<div class="text-start">
                    <p class="mb-2">You are about to save your SALN declaration for <strong>${getComplianceYear()}</strong>.</p>
                    <p class="mb-2 text-muted small">All information across all tabs will be finalized:</p>
                    <ul class="text-muted small mb-0 ps-3">
                        <li>Declarant Profile &amp; Government ID</li>
                        <li>Children, Real Assets, Personal Assets</li>
                        <li>Liabilities, Business Interests, Gov't Relatives</li>
                        <li>Spouse Profile &amp; all Spouse data</li>
                    </ul>
                </div>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: 'var(--primary)',
                cancelButtonColor: '#adb5bd',
                confirmButtonText: '<i class="bi bi-shield-check me-2"></i>Save Declaration',
                cancelButtonText: 'Cancel',
                reverseButtons: true,
                padding: '2rem',
                customClass: {
                    title: 'fw-800 text-dark',
                    confirmButton: 'btn btn-success px-4 py-2 rounded-3 fw-bold',
                    cancelButton: 'btn btn-light px-4 py-2 rounded-3 fw-bold'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    const btn = $(this);
                    const originalHtml = btn.html();
                    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Processing...');

                    const params = {
                        saln_id: currentSalnId,
                        compliance_for: complianceDate,
                        compliance_type: complianceType,
                        filing_type: filingType,
                        // Passing declarant and spouse fields as well to ensure they are synchronized in one go
                        declarant_position: $("#declarant_position").val(),
                        declarant_agency: $("#declarant_agency").val(),
                        declarant_office: $("#declarant_address").val(),
                        declarant_government_id_issued: $("#declarant_issued_id").val(),
                        declarant_government_id_no: $("#declarant_id_no").val(),
                        declarant_date_issued: $("#declarant_date_issued").val(),
                        
                        spouse_position: $("#spouse_position").val(),
                        spouse_agency: $("#spouse_agency").val(),
                        spouse_office: $("#spouse_address").val(),
                        spouse_government_id_issued: $("#spouse_issued_id").val(),
                        spouse_government_id_no: $("#spouse_id_no").val(),
                        spouse_date_issued: $("#spouse_date_issued").val(),
                        
                        spouse_fname: $("#spouse_fname").val(),
                        spouse_mname: $("#spouse_mname").val(),
                        spouse_lname: $("#spouse_lname").val()
                    };

                    fetch('{{ route('updateSalnCompliance') }}', {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        body: JSON.stringify(params)
                    })
                    .then(res => res.json())
                    .then(data => {
                        btn.prop('disabled', false).html(originalHtml);
                        if (data.code == 200) {
                            Swal.fire({
                                title: 'Declaration Saved!',
                                text: 'Your SALN for ' + getComplianceYear() + ' has been successfully synchronized.',
                                icon: 'success',
                                confirmButtonColor: 'var(--primary)'
                            }).then(() => {
                                currentSalnSaved = true;
                                saln_form_modal.hide(); // hidden handler reloads the list
                            });
                        } else {
                            toastr.error(data.message || "Failed to finalize SALN", "Error");
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        btn.prop('disabled', false).html(originalHtml);
                        toastr.error("A network error occurred", "Error");
                    });
                }
            });
        });
    });

    function getDeclarant(year) {
        return fetch('{{ route('getDeclarant') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log(data.message)
                    return;
                }

                data.results.forEach(it => {
                    $("#declarant_fname").val(it.fname);
                    $("#declarant_mname").val(it.mname);
                    $("#declarant_lname").val(it.lname);
                    $("#declarant_position").val(it.position);
                    $("#declarant_agency").val(it.agency);
                    $("#declarant_address").val(it.office);
                    $("#declarant_issued_id").val(it.government_id_issued);
                    $("#declarant_id_no").val(it.government_id_no);
                    $("#declarant_date_issued").val(it.date_issued);
                });

            }).catch(err => {
            console.log(err);
        })
    }

    function getDeclarantSpouse(year) {
        return fetch('{{ route('getDeclarantSpouse') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log(data.message)
                    return;
                }

                data.results.forEach(it => {
                    $("#spouse_fname").val(it.spouse_fname);
                    $("#spouse_mname").val(it.spouse_mname);
                    $("#spouse_lname").val(it.spouse_lname);
                    $("#spouse_position").val(it.position);
                    $("#spouse_agency").val(it.agency);
                    $("#spouse_address").val(it.office);
                    $("#spouse_issued_id").val(it.government_id_issued);
                    $("#spouse_id_no").val(it.government_id_no);
                    $("#spouse_date_issued").val(it.date_issued);
                });

            }).catch(err => {
            console.log(err);
        })
    }

    function getChildren(year) {
        return fetch('{{ route('getChildren') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log()
                    return;
                }

                $("#children_list").empty();
                data.results.forEach(it => $("#children_list").append(salnBuildViewRow('children', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getRealProperties(year) {
        return fetch('{{ route('getRealProperties') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log()
                    return;
                }

                $("#real_properties_list").empty();
                data.results.forEach(it => $("#real_properties_list").append(salnBuildViewRow('real', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getPersonalProperties(year) {
        return fetch('{{ route('getPersonalProperties') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log()
                    return;
                }

                $("#personal_properties_list").empty();
                data.results.forEach(it => $("#personal_properties_list").append(salnBuildViewRow('personal', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getLiabilities(year) {
        return fetch('{{ route('getLiabilities') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log()
                    return;
                    7
                }

                $("#liabilities_list").empty();
                data.results.forEach(it => $("#liabilities_list").append(salnBuildViewRow('liabilities', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getBusinessInterest(year) {
        return fetch('{{ route('getBusinessInterest') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log(data.message);
                    return;
                }

                $("#business_interest_list").empty();
                data.results.forEach(it => $("#business_interest_list").append(salnBuildViewRow('business', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getGovernmentRelative(year) {
        return fetch('{{ route('getGovernmentRelative') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log(data.message);
                    return;
                }

                $("#government_relative_list").empty();
                data.results.forEach(it => $("#government_relative_list").append(salnBuildViewRow('relatives', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function getMarriages(year) {
        return fetch('{{ route('getMarriages') }}?saln_id=' + currentSalnId, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    console.log(data.message);
                    return;
                }

                $("#marriages_list").empty();
                data.results.forEach(it => $("#marriages_list").append(salnBuildViewRow('marriages', it)));
            }).catch(err => {
            console.log(err);
        })
    }

    function deleteChildren(id) {
        Swal.fire({
            title: 'Delete Child Record?',
            text: "Are you sure you want to remove this child's information?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, Delete',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('{{ route('deleteSalnChildren') }}', {
                    method: "DELETE",
                    headers: {
                        "Content-Type": "application/json",
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({id: id})
                })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }
                    toastr.success(data.message, "Deleted");
                    getChildren();
                }).catch(err => {
                    console.log(err);
                })
            }
        });
    }

    function deleteRealProperties(id) {
        Swal.fire({
            title: 'Remove Asset?',
            text: "Are you sure you want to delete this real property entry?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, Delete',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('{{ route('deleteRealProperties') }}', {
                    method: "DELETE",
                    headers: {
                        "Content-Type": "application/json",
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({id: id})
                })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }
                    toastr.success(data.message, "Removed");
                    getRealProperties();
                }).catch(err => {
                    console.log(err);
                })
            }
        });
    }

    function deletePersonalProperties(id) {
        Swal.fire({
            title: 'Remove Personal Property?',
            text: "Are you sure you want to delete this entry?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, Delete',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('{{ route('deletePersonalProperties') }}', {
                    method: "DELETE",
                    headers: {
                        "Content-Type": "application/json",
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({id: id})
                })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }
                    toastr.success(data.message, "Removed");
                    getPersonalProperties();
                }).catch(err => {
                    console.log(err);
                })
            }
        });
    }

    function deleteLiabilities(id) {
        Swal.fire({
            title: 'Remove Liability?',
            text: "Are you sure you want to delete this liability record?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, Delete',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('{{ route('deleteLiabilities') }}', {
                    method: "DELETE",
                    headers: {
                        "Content-Type": "application/json",
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({id: id})
                })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }
                    toastr.success(data.message, "Removed");
                    getLiabilities();
                }).catch(err => {
                    console.log(err);
                })
            }
        });
    }

    function deleteBusinessInterest(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteBusinessInterest') }}', {
                method: "DELETE",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({id: id})
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    toastr.success(data.message, "Information");
                    getBusinessInterest();
                }).catch(err => {
                console.log(err);
            })
        }
    }

    function deleteGovernmentRelative(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteGovernmentRelative') }}', {
                method: "DELETE",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({id: id})
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    toastr.success(data.message, "Information");
                    getGovernmentRelative();
                }).catch(err => {
                console.log(err);
            })
        }
    }

    function deleteMarriage(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteMarriage') }}', {
                method: "DELETE",
                headers: {
                    "Content-Type": "application/json",
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({id: id})
            })
                .then(res => res.json())
                .then(data => {
                    if (data.code == 500) {
                        toastr.error(data.message, "Ooops");
                        return;
                    }

                    toastr.success(data.message, "Information");
                    getMarriages();
                }).catch(err => {
                console.log(err);
            })
        }
    }

    function editChildren(id) {
        const name = $("#children_" + id + " td:eq(0)").text();
        const birthdate = $("#children_" + id + " td:eq(1)").text();

        children_id = id;
        $("#children_name").val(name);
        $("#children_birthdate").val(moment(birthdate, "MM/DD/YYYY").format("YYYY-MM-DD"));
        children_modal.toggle();
    }

    function editRealProperties(id) {
        is_spouse_real_properties = false;
        const description = $("#real_properties_" + id + " td:eq(0)").text();
        const kind = $("#real_properties_" + id + " td:eq(1)").text();
        const exact_location = $("#real_properties_" + id + " td:eq(2)").text();
        const assessed_value = $("#real_properties_" + id + " td:eq(3)").text();
        const current_fair = $("#real_properties_" + id + " td:eq(4)").text();
        const acquisition_year = $("#real_properties_" + id + " td:eq(5)").text();
        const acquisition_mode = $("#real_properties_" + id + " td:eq(6)").text();
        const acquisition_cost = $("#real_properties_" + id + " td:eq(7)").text();

        real_properties_id = id;
        $("#real_description").val(description);
        $("#real_kind").val(kind);
        $("#real_location").val(exact_location);
        $("#real_assessed_value").val(assessed_value);
        $("#real_current_fair").val(current_fair);
        $("#real_acquisition_year").val(acquisition_year);
        $("#real_acquisition_mode").val(acquisition_mode);
        $("#real_acquisition_cost").val(acquisition_cost);
        real_properties_modal.toggle();
    }

    function editPersonalProperties(id) {
        is_spouse_personal_properties = false;
        const gadget = $("#personal_properties_" + id + " td:eq(0)").text();
        const various_years = $("#personal_properties_" + id + " td:eq(1)").text();
        const acquisition_cost = $("#personal_properties_" + id + " td:eq(2)").text();

        personal_properties_id = id;
        $("#personal_gadget").val(gadget);
        $("#personal_various_years").val(various_years);
        $("#personal_acquisition_cost").val(acquisition_cost);
        personal_properties_modal.toggle();
    }

    function editLiabilities(id) {
        is_spouse_liabilities = false;
        const nature = $("#liabilities_" + id + " td:eq(0)").text();
        const creditors_name = $("#liabilities_" + id + " td:eq(1)").text();
        const oustanding_balance = $("#liabilities_" + id + " td:eq(2)").text();

        liabilities_id = id;
        $("#liabilities_nature").val(nature);
        $("#liabilities_creditors_name").val(creditors_name);
        $("#liabilities_outstanding_balance").val(oustanding_balance);
        liabilities_modal.toggle();
    }

    function editBusinessInterest(id) {
        is_spouse_business_interest = false;
        const enterprise = $("#business_interest_" + id + " td:eq(0)").text();
        const address = $("#business_interest_" + id + " td:eq(1)").text();
        const nature = $("#business_interest_" + id + " td:eq(2)").text();
        const date_acquisition = $("#business_interest_" + id + " td:eq(3)").text();

        business_interest_id = id;
        $("#business_enterprise").val(enterprise);
        $("#business_address").val(address);
        $("#business_nature").val(nature);
        $("#business_date_acquisition").val(moment(date_acquisition).format("YYYY-MM-DD"));
        business_interest_modal.toggle();
    }

    function editGovernmentRelative(id) {
        const name = $("#government_" + id + " td:eq(0)").text();
        const relationship = $("#government_" + id + " td:eq(1)").text();
        const position = $("#government_" + id + " td:eq(2)").text();
        const agency = $("#government_" + id + " td:eq(3)").text();

        government_relative_id = id;
        $("#relative_name").val(name);
        $("#relative_relationship").val(relationship);
        $("#relative_position").val(position);
        $("#relative_agency").val(agency);
        government_relative_modal.toggle();
    }

    function editMarriage(id) {
        const spouse = $("#marriage_" + id + " td:eq(0)").text();
        marriages_id = id;
        $("#spouse_name").val(spouse);
        marriages_modal.toggle();
    }
    // Redundant spouse functions removed

    function deleteSpouseRealProperties(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteSpouseRealProperties') }}', {
                method: "DELETE",
                headers: { "Content-Type": "application/json", 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                body: JSON.stringify({id: id})
            }).then(res => res.json()).then(data => {
                if (data.code == 500) { toastr.error(data.message, "Ooops"); return; }
                toastr.success(data.message, "Information");
                getSpouseRealProperties();
            }).catch(e => console.log(e));
        }
    }

    function deleteSpousePersonalProperties(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteSpousePersonalProperties') }}', {
                method: "DELETE",
                headers: { "Content-Type": "application/json", 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                body: JSON.stringify({id: id})
            }).then(res => res.json()).then(data => {
                if (data.code == 500) { toastr.error(data.message, "Ooops"); return; }
                toastr.success(data.message, "Information");
                getSpousePersonalProperties();
            }).catch(e => console.log(e));
        }
    }

    function deleteSpouseLiabilities(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteSpouseLiabilities') }}', {
                method: "DELETE",
                headers: { "Content-Type": "application/json", 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                body: JSON.stringify({id: id})
            }).then(res => res.json()).then(data => {
                if (data.code == 500) { toastr.error(data.message, "Ooops"); return; }
                toastr.success(data.message, "Information");
                getSpouseLiabilities();
            }).catch(e => console.log(e));
        }
    }

    function deleteSpouseBusinessInterest(id) {
        if (confirm("Are you sure you want to delete this record?")) {
            fetch('{{ route('deleteSpouseBusinessInterest') }}', {
                method: "DELETE",
                headers: { "Content-Type": "application/json", 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                body: JSON.stringify({id: id})
            }).then(res => res.json()).then(data => {
                if (data.code == 500) { toastr.error(data.message, "Ooops"); return; }
                toastr.success(data.message, "Information");
                getSpouseBusinessInterest();
            }).catch(e => console.log(e));
        }
    }

    function editSpouseRealProperties(id) {
        const description = $("#spouse_real_properties_" + id + " td:eq(0)").text();
        const kind = $("#spouse_real_properties_" + id + " td:eq(1)").text();
        const exact_location = $("#spouse_real_properties_" + id + " td:eq(2)").text();
        const assessed_value = $("#spouse_real_properties_" + id + " td:eq(3)").text();
        const current_fair = $("#spouse_real_properties_" + id + " td:eq(4)").text();
        const acquisition_year = $("#spouse_real_properties_" + id + " td:eq(5)").text();
        const acquisition_mode = $("#spouse_real_properties_" + id + " td:eq(6)").text();
        const acquisition_cost = $("#spouse_real_properties_" + id + " td:eq(7)").text();

        spouse_real_properties_id = id;
        $("#spouse_real_description").val(description);
        $("#spouse_real_kind").val(kind);
        $("#spouse_real_location").val(exact_location);
        $("#spouse_real_assessed_value").val(assessed_value);
        $("#spouse_real_current_fair").val(current_fair);
        $("#spouse_real_acquisition_year").val(acquisition_year);
        $("#spouse_real_acquisition_mode").val(acquisition_mode);
        $("#spouse_real_acquisition_cost").val(acquisition_cost);
        spouse_real_properties_modal.toggle();
    }

    function editSpousePersonalProperties(id) {
        const gadget = $("#spouse_personal_properties_" + id + " td:eq(0)").text();
        const various_years = $("#spouse_personal_properties_" + id + " td:eq(1)").text();
        const acquisition_cost = $("#spouse_personal_properties_" + id + " td:eq(2)").text();

        spouse_personal_properties_id = id;
        $("#spouse_personal_gadget").val(gadget);
        $("#spouse_personal_various_years").val(various_years);
        $("#spouse_personal_acquisition_cost").val(acquisition_cost);
        spouse_personal_properties_modal.toggle();
    }

    function editSpouseLiabilities(id) {
        const nature = $("#spouse_liabilities_" + id + " td:eq(0)").text();
        const creditors_name = $("#spouse_liabilities_" + id + " td:eq(1)").text();
        const oustanding_balance = $("#spouse_liabilities_" + id + " td:eq(2)").text();

        spouse_liabilities_id = id;
        $("#spouse_liabilities_nature").val(nature);
        $("#spouse_liabilities_creditors_name").val(creditors_name);
        $("#spouse_liabilities_outstanding_balance").val(oustanding_balance);
        spouse_liabilities_modal.toggle();
    }

    function editSpouseBusinessInterest(id) {
        const enterprise = $("#spouse_business_interest_" + id + " td:eq(0)").text();
        const address = $("#spouse_business_interest_" + id + " td:eq(1)").text();
        const nature = $("#spouse_business_interest_" + id + " td:eq(2)").text();
        const date_acquisition = $("#spouse_business_interest_" + id + " td:eq(3)").text();

        spouse_business_interest_id = id;
        $("#spouse_business_enterprise").val(enterprise);
        $("#spouse_business_address").val(address);
        $("#spouse_business_nature").val(nature);
        $("#spouse_business_date_acquisition").val(moment(date_acquisition).format("YYYY-MM-DD"));
        spouse_business_interest_modal.toggle();
    }
    // ==================== SALN HISTORICAL LIST FUNCTIONS ====================

    function loadSalnRecords() {
        const filterYear = $("#filter_compliance_year").val();
        const container = $("#saln_records_container");
        const emptyState = $("#saln_empty_state");

        fetch('{{ route('getSalnYears') }}', { method: "GET" })
            .then(res => res.json())
            .then(data => {
                container.empty();

                if (data.code == 500 || !data.results || data.results.length === 0) {
                    container.append(`
                        <div class="empty-state" id="saln_empty_state">
                            <i class="bi bi-archive d-block"></i>
                            <h5>No SALN Records Found</h5>
                            <p>Click "Create New SALN" to start your first declaration.</p>
                        </div>
                    `);
                    $("#saln_count").text("0");
                    return;
                }

                let years = data.results;

                // Apply filter
                if (filterYear && filterYear !== "") {
                    years = years.filter(y => y.year == filterYear);
                }

                if (years.length === 0) {
                    container.append(`
                        <div class="empty-state">
                            <i class="bi bi-search d-block"></i>
                            <h5>No Records for ${filterYear}</h5>
                            <p>No SALN submissions found for the selected year.</p>
                        </div>
                    `);
                    $("#saln_count").text("0");
                    return;
                }

                $("#saln_count").text(years.length);

                years.forEach(record => {
                    const year = record.year || 'N/A';
                    const complianceDate = record.compliance_for || '';
                    const formattedDate = complianceDate ? new Date(complianceDate).toLocaleDateString('en-PH', { year: 'numeric', month: 'long', day: 'numeric' }) : 'N/A';
                    const filingType = record.filing_type || 'Not Applicable';
                    const complianceType = record.compliance_type || 'Annual Filing';
                    const totalAssets = record.total_assets ? parseFloat(record.total_assets).toLocaleString('en-PH', {minimumFractionDigits: 2}) : '0.00';
                    const totalLiabilities = record.total_liabilities ? parseFloat(record.total_liabilities).toLocaleString('en-PH', {minimumFractionDigits: 2}) : '0.00';
                    const netWorth = record.net_worth ? parseFloat(record.net_worth).toLocaleString('en-PH', {minimumFractionDigits: 2}) : '0.00';

                    let filingBadgeClass = 'na';
                    if (filingType === 'Joint Filing') filingBadgeClass = 'joint';
                    else if (filingType === 'Separate Filing') filingBadgeClass = 'separate';

                    const card = `
                    <div class="saln-record-card">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <div class="saln-year-badge">${year}</div>
                            </div>
                            <div class="col">
                                <div class="row gx-4">
                                    <div class="col-md-3">
                                        <div class="saln-info-label">Compliance Date</div>
                                        <div class="saln-info-value">${formattedDate}</div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="saln-info-label">Filing Mode</div>
                                        <div class="mt-1"><span class="filing-badge ${filingBadgeClass}">${filingType}</span></div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="saln-info-label">Total Assets</div>
                                        <div class="saln-info-value text-dark">₱${totalAssets}</div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="saln-info-label">Liabilities</div>
                                        <div class="saln-info-value text-danger">₱${totalLiabilities}</div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="saln-info-label text-success">Net Worth</div>
                                        <div class="saln-networth-value">₱${netWorth}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-auto">
                                <div class="d-flex gap-2">
                                    <button class="btn btn-action btn-edit" onclick="openSalnForEditing(${record.id})" title="Edit Record">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button class="btn btn-action btn-delete" onclick="deleteSalnYear(${record.id}, '${formattedDate}')" title="Delete Record">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>`;
                    container.append(card);
                });
            }).catch(err => {
                console.log(err);
                container.empty();
                container.append(`
                    <div class="empty-state">
                        <i class="bi bi-exclamation-triangle d-block"></i>
                        <h5>Error Loading Records</h5>
                        <p>Could not load SALN records. Please try refreshing the page.</p>
                    </div>
                `);
            });
    }

    function openSalnForEditing(salnId) {
        currentSalnId = salnId;
        currentSalnIsNew = false;
        currentSalnSaved = false;

        $("#salnFormModalLabel").text('Edit SALN');
        saln_form_modal.show();
        $("#saln_loader_overlay").show();

        // Fetch this SALN to populate the As Of date and filing fields
        fetch('{{ route('getSalnByYear') }}?saln_id=' + salnId, { method: "GET" })
            .then(res => res.json())
            .then(data => {
                if (data.code == 200 && data.results && data.results.declarant) {
                    const compDate = data.results.declarant.compliance_for;
                    if (compDate) {
                        // YYYY-MM-DD read as parts (new Date() would apply a timezone)
                        const [y, m, d] = String(compDate).substring(0, 10).split('-').map(Number);
                        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June',
                            'July', 'August', 'September', 'October', 'November', 'December'];
                        $("#as_of_month").val(monthNames[m - 1]);
                        $("#as_of_day").val(d);
                        $("#as_of_year").val(y);
                    }
                    if (data.results.declarant.filing_type) {
                        $("input[name='filing_type'][value='" + data.results.declarant.filing_type + "']").prop('checked', true);
                    }
                    if (data.results.declarant.compliance_type) {
                        $("input[name='compliance_for'][value='" + data.results.declarant.compliance_type + "']").prop('checked', true);
                    }
                    
                    updateFooterStatusDisplay();
                    reloadAllSalnSections().finally(() => {
                        $("#saln_loader_overlay").hide();
                    });
                } else {
                    $("#saln_loader_overlay").hide();
                    toastr.error(data.message || 'SALN record not found', 'Error');
                }
            })
            .catch(() => {
                $("#saln_loader_overlay").hide();
            });
    }

    // Loads every section of the SALN in currentSalnId (dateOrYear is unused, kept for old callers)
    function reloadAllSalnSections(dateOrYear, skipDeclarant = false) {
        const promises = [];
        if (!skipDeclarant) {
            promises.push(getDeclarant(dateOrYear));
            promises.push(getDeclarantSpouse(dateOrYear));
        }
        promises.push(getChildren(dateOrYear));
        promises.push(getRealProperties(dateOrYear));
        promises.push(getPersonalProperties(dateOrYear));
        promises.push(getLiabilities(dateOrYear));
        promises.push(getBusinessInterest(dateOrYear));
        promises.push(getGovernmentRelative(dateOrYear));
        promises.push(getMarriages(dateOrYear));
        promises.push(getSpouseRealProperties(dateOrYear));
        promises.push(getSpousePersonalProperties(dateOrYear));
        promises.push(getSpouseLiabilities(dateOrYear));
        promises.push(getSpouseBusinessInterest(dateOrYear));
        
        return Promise.all(promises);
    }

    function deleteSalnRequest(salnId) {
        return fetch('{{ route('deleteSalnRecord') }}', {
            method: "DELETE",
            headers: {
                "Content-Type": "application/json",
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            body: JSON.stringify({ saln_id: salnId })
        })
        .then(res => res.json())
        .then(data => {
            if (data.code != 200) {
                toastr.error(data.message || "Failed to delete SALN record", "Ooops");
                return false;
            }
            return true;
        })
        .catch(err => {
            console.log(err);
            toastr.error("Failed to delete SALN record", "Error");
            return false;
        });
    }

    function deleteSalnYear(salnId, label) {
        if (confirm("Are you sure you want to delete this SALN record? This action cannot be undone.")) {
            deleteSalnRequest(salnId).then(ok => {
                if (!ok) return;
                toastr.success("SALN record as of " + (label || '') + " has been deleted.", "Deleted");
                loadSalnRecords();
            });
        }
    }

    function getSpouseRealProperties(year) {
        return fetch('{{ route('getSpouseRealProperties') }}?saln_id=' + currentSalnId, { method: "GET" })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) return;
                $("#spouse_real_properties_list").empty();
                data.results.forEach(it => $("#spouse_real_properties_list").append(salnBuildViewRow('spouse_real', it)));
            });
    }

    function getSpousePersonalProperties(year) {
        return fetch('{{ route('getSpousePersonalProperties') }}?saln_id=' + currentSalnId, { method: "GET" })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) return;
                $("#spouse_personal_properties_list").empty();
                data.results.forEach(it => $("#spouse_personal_properties_list").append(salnBuildViewRow('spouse_personal', it)));
            });
    }

    function getSpouseLiabilities(year) {
        return fetch('{{ route('getSpouseLiabilities') }}?saln_id=' + currentSalnId, { method: "GET" })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) return;
                $("#spouse_liabilities_list").empty();
                data.results.forEach(it => $("#spouse_liabilities_list").append(salnBuildViewRow('spouse_liabilities', it)));
            });
    }

    function getSpouseBusinessInterest(year) {
        return fetch('{{ route('getSpouseBusinessInterest') }}?saln_id=' + currentSalnId, { method: "GET" })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) return;
                $("#spouse_business_interest_list").empty();
                data.results.forEach(it => $("#spouse_business_interest_list").append(salnBuildViewRow('spouse_business', it)));
            });
    }

    /** ================================================
     *  SALN INLINE EDITING ENGINE
     * ================================================ */
    // A table is "busy" while it has an open inline row (new or being edited).
    // Read from the DOM, not a flag: the lists are re-rendered on prefill/reload,
    // which drops an open row, and a flag would then stay stuck and block every add.
    function salnInlineBusy(cfgKey) {
        return $(SALN_INLINE_CFG[cfgKey].tbody).find('tr.saln-inline-row').length > 0;
    }

    const SALN_INLINE_CFG = {
        children: {
            tbody: '#children_list', addBtn: '#btn_add_children',
            endpoint: '{{ route("insertSalnChildren") }}',
            deleteEndpoint: '{{ route("deleteSalnChildren") }}',
            reload: () => getChildren(),
            fields: [
                { key: 'name',      label: 'Full Name',    type: 'text' },
                { key: 'birthdate', label: 'Date of Birth', type: 'date',
                  display: v => v ? moment(v).format('MM/DD/YYYY') : '' }
            ]
        },
        real: {
            tbody: '#real_properties_list', addBtn: '#btn_add_real_properties',
            endpoint: '{{ route("insertRealProperties") }}',
            deleteEndpoint: '{{ route("deleteRealProperties") }}',
            reload: () => getRealProperties(),
            fields: [
                { key: 'description',      label: 'Description',  type: 'text' },
                { key: 'kind',             label: 'Kind',          type: 'text' },
                { key: 'exact_location',   label: 'Location',      type: 'text' },
                { key: 'assessed_value',   label: 'Assessed Val',  type: 'number', step: '0.01' },
                { key: 'current_fair',     label: 'Market Val',    type: 'number', step: '0.01' },
                { key: 'acquisition_year', label: 'Year',          type: 'number', min: '1900', max: '2099' },
                { key: 'acquisition_mode', label: 'Mode',          type: 'text' },
                { key: 'acquisition_cost', label: 'Acq. Cost',     type: 'number', step: '0.01' }
            ]
        },
        personal: {
            tbody: '#personal_properties_list', addBtn: '#btn_add_personal_properties',
            endpoint: '{{ route("insertPersonalProperties") }}',
            deleteEndpoint: '{{ route("deletePersonalProperties") }}',
            reload: () => getPersonalProperties(),
            fields: [
                { key: 'gadget',           label: 'Gadgets/Appliances', type: 'text' },
                { key: 'various_years',    label: 'Various Years',      type: 'text' },
                { key: 'acquisition_cost', label: 'Acq. Cost',          type: 'number', step: '0.01' }
            ]
        },
        liabilities: {
            tbody: '#liabilities_list', addBtn: '#btn_add_liabilities',
            endpoint: '{{ route("insertLiabilities") }}',
            deleteEndpoint: '{{ route("deleteLiabilities") }}',
            reload: () => getLiabilities(),
            fields: [
                { key: 'nature',              label: 'Nature',             type: 'text' },
                { key: 'creditors_name',      label: 'Name of Creditors',  type: 'text' },
                { key: 'outstanding_balance', label: 'Bal.',               type: 'number', step: '0.01' }
            ]
        },
        business: {
            tbody: '#business_interest_list', addBtn: '#btn_add_business_interest',
            endpoint: '{{ route("insertBusinessInterest") }}',
            deleteEndpoint: '{{ route("deleteBusinessInterest") }}',
            reload: () => getBusinessInterest(),
            fields: [
                { key: 'enterprise',       label: 'Entity/Business',    type: 'text' },
                { key: 'address',          label: 'Address',            type: 'text' },
                { key: 'nature',           label: 'Nature of Interest', type: 'text' },
                { key: 'date_acquisition', label: 'Acq. Date',          type: 'date',
                  display: v => v ? moment(v).format('MM/DD/YYYY') : '' }
            ]
        },
        relatives: {
            tbody: '#government_relative_list', addBtn: '#btn_add_government_relative',
            endpoint: '{{ route("insertGovernmentRelative") }}',
            deleteEndpoint: '{{ route("deleteGovernmentRelative") }}',
            reload: () => getGovernmentRelative(),
            fields: [
                { key: 'name',         label: 'Name of Relative', type: 'text' },
                { key: 'relationship', label: 'Relationship',     type: 'text' },
                { key: 'position',     label: 'Position',         type: 'text' },
                { key: 'agency',       label: 'Agency/Address',   type: 'text' }
            ]
        },
        marriages: {
            tbody: '#marriages_list', addBtn: '#btn_add_marriages',
            endpoint: '{{ route("insertMarriages") }}',
            deleteEndpoint: '{{ route("deleteMarriage") }}',
            reload: () => getMarriages(),
            fields: [
                { key: 'spouse', label: 'Full Name of Spouse(s)', type: 'text' }
            ]
        },
        spouse_real: {
            tbody: '#spouse_real_properties_list', addBtn: '#spouse_btn_add_real_properties',
            endpoint: '{{ route("insertSpouseRealProperties") }}',
            deleteEndpoint: '{{ route("deleteSpouseRealProperties") }}',
            reload: () => getSpouseRealProperties(),
            fields: [
                { key: 'description',      label: 'Description',  type: 'text' },
                { key: 'kind',             label: 'Kind',          type: 'text' },
                { key: 'exact_location',   label: 'Location',      type: 'text' },
                { key: 'assessed_value',   label: 'Assessed Val',  type: 'number', step: '0.01' },
                { key: 'current_fair',     label: 'Market Val',    type: 'number', step: '0.01' },
                { key: 'acquisition_year', label: 'Year',          type: 'number', min: '1900', max: '2099' },
                { key: 'acquisition_mode', label: 'Mode',          type: 'text' },
                { key: 'acquisition_cost', label: 'Acq. Cost',     type: 'number', step: '0.01' }
            ]
        },
        spouse_personal: {
            tbody: '#spouse_personal_properties_list', addBtn: '#spouse_btn_add_personal_properties',
            endpoint: '{{ route("insertSpousePersonalProperties") }}',
            deleteEndpoint: '{{ route("deleteSpousePersonalProperties") }}',
            reload: () => getSpousePersonalProperties(),
            fields: [
                { key: 'gadget',           label: 'Gadgets/Appliances', type: 'text' },
                { key: 'various_years',    label: 'Various Years',      type: 'text' },
                { key: 'acquisition_cost', label: 'Acq. Cost',          type: 'number', step: '0.01' }
            ]
        },
        spouse_liabilities: {
            tbody: '#spouse_liabilities_list', addBtn: '#spouse_btn_add_liabilities',
            endpoint: '{{ route("insertSpouseLiabilities") }}',
            deleteEndpoint: '{{ route("deleteSpouseLiabilities") }}',
            reload: () => getSpouseLiabilities(),
            fields: [
                { key: 'nature',              label: 'Nature',            type: 'text' },
                { key: 'creditors_name',      label: 'Name of Creditors', type: 'text' },
                { key: 'outstanding_balance', label: 'Bal.',              type: 'number', step: '0.01' }
            ]
        },
        spouse_business: {
            tbody: '#spouse_business_interest_list', addBtn: '#spouse_btn_add_business_interest',
            endpoint: '{{ route("insertSpouseBusinessInterest") }}',
            deleteEndpoint: '{{ route("deleteSpouseBusinessInterest") }}',
            reload: () => getSpouseBusinessInterest(),
            fields: [
                { key: 'enterprise',       label: 'Entity/Business',    type: 'text' },
                { key: 'address',          label: 'Address',            type: 'text' },
                { key: 'nature',           label: 'Nature of Interest', type: 'text' },
                { key: 'date_acquisition', label: 'Acq. Date',          type: 'date',
                  display: v => v ? moment(v).format('MM/DD/YYYY') : '' }
            ]
        }
    };

    // Register add-button handlers via config
    $(function () {
        Object.keys(SALN_INLINE_CFG).forEach(cfgKey => {
            const cfg = SALN_INLINE_CFG[cfgKey];
            $(cfg.addBtn).off('click').on('click', function () { salnAddInlineRow(cfgKey); });
        });
    });

    function salnAddInlineRow(cfgKey) {
        if (salnInlineBusy(cfgKey)) {
            toastr.warning('Please confirm or cancel the current row first.', 'In Progress');
            $(SALN_INLINE_CFG[cfgKey].tbody).find('tr.saln-inline-row input').first().focus();
            return;
        }
        const cfg = SALN_INLINE_CFG[cfgKey];

        const inputCells = cfg.fields.map(f => {
            const extra  = f.step ? `step="${f.step}"` : '';
            const minMax = f.min  ? `min="${f.min}" max="${f.max}"` : '';
            return `<td><input class="saln-inline-input" type="${f.type}" ${extra} ${minMax} placeholder="${f.label}" data-key="${f.key}"></td>`;
        }).join('');

        const $row = $(`<tr class="saln-inline-row" data-id="0" data-cfg="${cfgKey}">
            ${inputCells}
            <td class="text-center" style="white-space:nowrap" data-row-menu="off">
                <button class="btn btn-action btn-edit" style="background:var(--primary);color:#fff;min-width:32px" title="Confirm"
                    onclick="salnConfirmInline(this,'${cfgKey}',0)">
                    <i class="bi bi-check-lg"></i>
                </button>
                <button class="btn btn-action btn-delete ms-1" style="min-width:32px" title="Cancel"
                    onclick="salnCancelInline(this,0,'${cfgKey}')">
                    <i class="bi bi-x-lg"></i>
                </button>
            </td>
        </tr>`);

        $(cfg.tbody).append($row);
        $row.find('input').first().focus();
    }

    function salnConfirmInline(btn, cfgKey, rowId) {
        const cfg  = SALN_INLINE_CFG[cfgKey];
        const $row = $(btn).closest('tr');
        const params = { saln_id: currentSalnId, compliance_for: getComplianceDate(), id: rowId };

        let valid = true;
        $row.find('input[data-key]').each(function () {
            const key   = $(this).data('key');
            const val   = $(this).val().trim();
            const field = cfg.fields.find(f => f.key === key);
            const send  = field && field.sendAs ? field.sendAs : key;
            $(this).removeClass('is-invalid');
            if (!val && !field.optional) {
                if (valid) { $(this).focus(); }
                $(this).addClass('is-invalid');
                valid = false;
            }
            params[send] = val;
        });

        if (!valid) { toastr.error('Please fill in all required fields.', 'Required'); return; }

        // Restore the button's own content after a failed save (it may carry a label)
        const originalHtml = $(btn).html();
        const $btn = $(btn).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

        fetch(cfg.endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            body: JSON.stringify(params)
        })
        .then(r => r.json())
        .then(data => {
            if (data.code == 500) {
                toastr.error(data.message, 'Error');
                $btn.prop('disabled', false).html(originalHtml);
                return;
            }
            cfg.reload();
        })
        .catch(() => {
            toastr.error('Network error', 'Error');
            $btn.prop('disabled', false).html(originalHtml);
        });
    }

    function salnCancelInline(btn, rowId, cfgKey) {
        const cfg  = SALN_INLINE_CFG[cfgKey];
        const $row = $(btn).closest('tr');

        if (rowId == 0) {
            $row.remove();
        } else {
            // Restore view mode from stored data
            const storedData = $row.data('row');
            if (storedData) {
                $row.replaceWith(salnBuildViewRow(cfgKey, storedData));
            } else {
                cfg.reload();
            }
        }
    }

    function salnEditInline(btn, cfgKey) {
        if (salnInlineBusy(cfgKey)) {
            toastr.warning('Please confirm or cancel the current row first.', 'In Progress');
            $(SALN_INLINE_CFG[cfgKey].tbody).find('tr.saln-inline-row input').first().focus();
            return;
        }
        const cfg     = SALN_INLINE_CFG[cfgKey];
        const $row    = $(btn).closest('tr');
        const rowData = $row.data('row');
        const rowId   = $row.data('id');
        if (!rowData) return;

        $row.addClass('saln-inline-row');

        const inputCells = cfg.fields.map(f => {
            const extra  = f.step ? `step="${f.step}"` : '';
            const minMax = f.min  ? `min="${f.min}" max="${f.max}"` : '';
            let val = rowData[f.key] !== null && rowData[f.key] !== undefined ? rowData[f.key] : '';
            if (f.type === 'date' && val) val = moment(val).format('YYYY-MM-DD');
            return `<td><input class="saln-inline-input" type="${f.type}" ${extra} ${minMax} value="${String(val).replace(/"/g, '&quot;')}" data-key="${f.key}"></td>`;
        }).join('');

        $row.html(`${inputCells}
            <td class="text-center" style="white-space:nowrap" data-row-menu="off">
                <button class="btn btn-action btn-edit" style="background:var(--primary);color:#fff;min-width:32px" title="Confirm"
                    onclick="salnConfirmInline(this,'${cfgKey}',${rowId})">
                    <i class="bi bi-check-lg"></i>
                </button>
                <button class="btn btn-action btn-delete ms-1" style="min-width:32px" title="Cancel"
                    onclick="salnCancelInline(this,${rowId},'${cfgKey}')">
                    <i class="bi bi-x-lg"></i>
                </button>
            </td>`);

        $row.find('input').first().focus();
    }

    function salnDeleteInline(btn, cfgKey, rowId) {
        const cfg = SALN_INLINE_CFG[cfgKey];
        Swal.fire({
            title: 'Delete Entry?',
            text: 'Are you sure you want to remove this entry?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#adb5bd',
            confirmButtonText: 'Yes, Delete',
            reverseButtons: true
        }).then(result => {
            if (!result.isConfirmed) return;
            fetch(cfg.deleteEndpoint, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                body: JSON.stringify({ id: rowId })
            })
            .then(r => r.json())
            .then(data => {
                if (data.code == 500) { toastr.error(data.message, 'Error'); return; }
                $(btn).closest('tr').fadeOut(200, function () { $(this).remove(); });
            })
            .catch(() => toastr.error('Network error', 'Error'));
        });
    }

    function salnBuildViewRow(cfgKey, data) {
        const cfg = SALN_INLINE_CFG[cfgKey];
        const id  = data.id || 0;

        const cells = cfg.fields.map(f => {
            let val = data[f.key] !== null && data[f.key] !== undefined ? data[f.key] : '';
            if (f.display) val = f.display(val);
            return `<td>${val}</td>`;
        }).join('');

        const $tr = $(`<tr data-id="${id}" data-cfg="${cfgKey}">
            ${cells}
            <td class="text-center" style="white-space:nowrap">
                <button class="btn btn-action btn-edit me-1" title="Edit"
                    onclick="salnEditInline(this,'${cfgKey}')">
                    <i class="bi bi-pencil"></i>
                </button>
                <button class="btn btn-action btn-delete ms-1" title="Delete"
                    onclick="salnDeleteInline(this,'${cfgKey}',${id})">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        </tr>`);

        $tr.data('row', data);
        return $tr;
    }
</script>
