
// $('#tableVerifikasi').DataTable({
//     responsive: true,
//     autoWidth: false
// });

// $('#tableHistory').DataTable({
//     responsive: true,
//     autoWidth: false
// });

$(document).on('click', '.btn-verifikasi', function () {

    const button = $(this);
    const id = button.data('id');

    Swal.fire({
        title: 'Verifikasi Iklan?',
        text: 'Iklan akan diaktifkan setelah diverifikasi',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Verifikasi',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#16a34a',
        cancelButtonColor: '#d33'
    }).then((result) => {

        if (!result.isConfirmed) {
            return;
        }

        const originalText = button.html();

        button.prop('disabled', true);

        button.html(`
                <span class="spinner-border spinner-border-sm"></span>
                Loading...
            `);

        $.ajax({
            url: `/verifikasi/${id}`,
            type: 'POST',
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
            },

            success: function (result) {

                if (result.success) {

                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: result.message,
                        timer: 1800,
                        showConfirmButton: false
                    });

                    const row = $(`#row-${id}`);

                    row.css({
                        transition: 'all 0.3s ease',
                        opacity: '0',
                        transform: 'translateX(20px)'
                    });

                    setTimeout(() => {
                        row.remove();
                    }, 300);

                } else {

                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: result.message
                    });

                    button.prop('disabled', false);
                    button.html(originalText);

                }

            },

            error: function () {

                Swal.fire({
                    icon: 'error',
                    title: 'Terjadi Kesalahan',
                    text: 'Server gagal memproses permintaan'
                });

                button.prop('disabled', false);
                button.html(originalText);

            }

        });

    });

});

$(document).on('click', '.btn-lihat-media', function () {

    const media = $(this).data('media');

    let content = '';

    if (
        media.endsWith('.mp4') ||
        media.endsWith('.webm') ||
        media.endsWith('.ogg')
    ) {

        content = `
                <video controls
                       class="w-100 rounded"
                       style="max-height:75vh">
                    <source src="../../storage/${media}">
                </video>
            `;

    } else {

        content = `
                <img src="../../storage/${media}"
                     class="img-fluid rounded shadow"
                     style="max-height:75vh;object-fit:contain;">
            `;

    }

    $('#mediaContainer').html(content);

    $('#mediaModal').modal('show');

});
$(document).on('click', '.btn-tolak', function () {
    const button = $(this);
    const id = button.data('id');
    Swal.fire({
        title: 'Tolak Iklan?',
        text: 'Tulis alasan penolakan untuk partner',
        icon: 'warning',
        input: 'textarea',
        inputPlaceholder: 'Alasan penolakan...',
        showCancelButton: true,
        confirmButtonText: 'Ya, Tolak',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#d33',
        inputValidator: (v) => !v ? 'Alasan wajib diisi' : undefined
    }).then((result) => {
        if (!result.isConfirmed) return;
        $.ajax({
            url: `/verifikasi/${id}/tolak`,
            type: 'POST',
            data: { _token: $('meta[name="csrf-token"]').attr('content'), reason: result.value },
            success: function (res) {
                if (res.success) { Swal.fire({ icon: 'success', title: 'Berhasil', text: res.message, timer: 1800, showConfirmButton: false }); $(`#row-${id}`).remove(); }
                else Swal.fire({ icon: 'error', title: 'Gagal', text: res.message });
            },
            error: function (xhr) { Swal.fire({ icon: 'error', title: 'Gagal', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Server gagal memproses permintaan' }); }
        });
    });
});
