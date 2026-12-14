<script>
    function getCivilService(id) {
        if (is_civil_loaded) return;
        fetch('{{route('getCivilService')}}?id=' + id, {
            method: "GET"
        })
            .then(res => res.json())
            .then(data => {
                if (data.code == 500) {
                    alert(data.message);
                    return;
                }

                is_civil_loaded = true;
                data.results.forEach(it => {
                    const license_no = (it.license_no) ? it.license_no : "";
                    const rating = (it.rating) ? it.rating : "";
                    const examination_place = (it.examination_place) ? it.examination_place : "";
                    const license_expiry = (it.license_expiry) ? moment(it.license_expiry).format("MM/DD/YYYY") : "";
                    const examination_date = (it.examination_date) ? moment(it.examination_date).format("MM/DD/YYYY") : "";
                    const examination_end_date = (it.examination_end_date) ? "-" + moment(it.examination_end_date).format("MM/DD/YYYY") : "";
                    let tr = `<tr id='civil_service_` + it.id + `'>`;
                    tr += `<td>` + it.career_service + `</td>`;
                    tr += `<td>` + rating + `</td>`
                    tr += `<td>` + examination_date + `` + examination_end_date + `</td>`;
                    tr += `<td>` + examination_place + `</td>`;
                    tr += `<td>` + license_no + `</td>`;
                    tr += `<td>` + license_expiry + `</td>`;
                    @if(Route::currentRouteName() == "profile")
                        tr += `<td>
                                <div class="d-flex justify-content-center gap-2 flex-wrap">
                                    <button type='button'  class="btn btn-action btn-edit" onClick="editCivilService(` + it.id + `)" title="Edit"><i class="bi bi-pencil"></i></button>
                                    <button type='button' class="btn btn-action btn-delete" title="Delete" onClick="deleteCivilService(` + it.id + `)"><i class="bi bi-trash"></i></button>
                                </div>
                            </td>`;
                    @else
                        tr += `<td></td>`;
                    @endif
                        tr += `</tr>`;
                    $("#civil_service_list").append(tr);
                });
            }).catch(err => {
            console.log(err);
        });
    }

    function insertUpdateCivilService(params) {
        fetch('{{ route('insertUpdateCivilService') }}', {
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
                    toastr.error(data.message, "Oops");
                    return;
                }

                const license_no = (params.license_no) ? params.license_no : "";
                const license_expiry = (params.license_expiry) ? moment(params.license_expiry).format("MM/DD/YYYY") : "";
                const rating = (params.rating) ? params.rating : "";
                const examination_place = (params.examination_place) ? params.examination_place : "";
                // Same formatting as getCivilService(): optional dates stay blank instead of "Invalid date"
                const examination_date = ((params.examination_date) ? moment(params.examination_date).format("MM/DD/YYYY") : "")
                    + ((params.examination_end_date) ? "-" + moment(params.examination_end_date).format("MM/DD/YYYY") : "");

                if (params.id == 0) {
                    //APPEND NEW ROW
                    const tr = `
                    <tr id='civil_service_` + data.id + `'>
                    <td>` + params.career_service + `</td>
                    <td>` + rating + `</td>
                    <td>` + examination_date + `</td>
                    <td>` + examination_place + `</td>
                    <td>` + license_no + `</td>
                    <td>` + license_expiry + `</td>
                    <td>
                        <div class="d-flex justify-content-center gap-2 flex-wrap">
                            <button type='button'  class="btn btn-action btn-edit" onClick="editCivilService(` + data.id + `)" title="Edit"><i class="bi bi-pencil"></i></button>
                            <button type='button' class="btn btn-action btn-delete" title="Delete" onClick="deleteCivilService(` + data.id + `)"><i class="bi bi-trash"></i></button>
                        </div>
                    </td>
                </tr>`;

                    $("#civil_service_list").append(tr);
                } else {
                    $("#civil_service_" + params.id + " td:eq(0)").text(params.career_service);
                    $("#civil_service_" + params.id + " td:eq(1)").text(rating);
                    $("#civil_service_" + params.id + " td:eq(2)").text(examination_date);
                    $("#civil_service_" + params.id + " td:eq(3)").text(examination_place);
                    $("#civil_service_" + params.id + " td:eq(4)").text(license_no);
                    $("#civil_service_" + params.id + " td:eq(5)").text(license_expiry);
                }

                civil_service_id = 0;
                $("#civil_service_career_service").val("");
                $("#civil_service_rating").val("");
                $("#civil_service_examination_date").val("");
                $("#civil_service_examination_place").val("");
                $("#civil_service_license_no").val("");
                $("#civil_service_license_expiry").val("");

                toastr.success(data.message, "Success");
            }).catch(err => {
            toastr.error(err, "Oops");
        });
    }

    function deleteCivilService(id) {
        if (!confirm("Are you sure you want to delete this career service?")) return;

        fetch('{{ route('deleteCivilService') }}', {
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
                    toastr.error(data.message, "Oops");
                    return;
                }

                $("#civil_service_" + id).remove();
                toastr.success(data.message, "Success");
            }).catch(err => {
            toastr.error(err, "Oops");
        });
    }
</script>
