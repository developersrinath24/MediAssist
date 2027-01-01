$(function () {

    let currentPage = 1;
    let sortBy = 'id';
    let sortOrder = 'desc';

    let searchTimer;
    let currentRequest = null;

    const config = window.userManagement;

    // Load records when the page opens.
    loadUsers();

    function getFilters() {

        return {
            search: $('#search').val().trim(),
            role: $('#role').val(),
            status: $('#status').val(),
            deleted: $('#deleted').val(),
            page: currentPage,
            per_page: $('#perPage').val(),
            sort_by: sortBy,
            sort_order: sortOrder
        };

    }

    function disableExports() {
        $('#exportExcel, #exportPdf')
            .removeAttr('href').addClass('disabled').attr('aria-disabled', 'true');
    }

    function loadUsers() {
        clearTimeout(searchTimer);
        const filters = getFilters();

        // Cancel any previous unfinished request.
        if (currentRequest) {
            currentRequest.abort();
        }

        $('#loading').removeClass('d-none');

        disableExports();

        $('#errorMessage').addClass('d-none');

        $('#usersBody').empty();

        $('#pagination').empty();

        $('#paginationInfo').text('');

        $('#totalUsers').text('Loading...');

        currentRequest = $.ajax({

            url: config.dataUrl,

            method: 'GET',

            data: filters,

            dataType: 'json',

            cache: false,

            success: function (response) {

                if (!response.success) {
                    showError('Unable to load users.');
                    return;
                }

                currentPage = response.pagination.page;

                renderUsers(response.users);

                renderPagination(response.pagination);

                updateSortIcons();

                // Use exactly the filters that produced the displayed rows.
                const params = new URLSearchParams(filters);
                params.delete('page');
                params.delete('per_page');
                $('#exportExcel').attr('href', config.excelUrl + '?' + params);
                $('#exportPdf').attr('href', config.pdfUrl + '?' + params);
                $('#exportExcel, #exportPdf').removeClass('disabled').removeAttr('aria-disabled');

            },

            error: function (xhr, status) {

                if (status === 'abort') {
                    return;
                }

                if (xhr.status === 401) {
                    window.location.href = config.loginUrl;
                    return;
                }

                if (xhr.status === 403) {
                    showError('Access denied.');
                    return;
                }

                showError('Unable to load users. Please try again.');

            },

            complete: function (xhr) {

                if (currentRequest === xhr) {
                    $('#loading').addClass('d-none');
                    currentRequest = null;
                }

            }

        });

    }

    function renderUsers(users) {

        const tbody = $('#usersBody');

        tbody.empty();

        if (users.length === 0) {

            const row = $('<tr>');

            const cell = $('<td>')
                .attr('colspan', 7)
                .addClass('text-center text-muted py-5')
                .text('No users found.');

            row.append(cell);

            tbody.append(row);

            return;
        }

        users.forEach(function (user) {

            const row = $('<tr>');

            row.append(
                $('<td>').text(user.id)
            );

            row.append(
                $('<td>')
                    .addClass('fw-semibold')
                    .text(user.name)
            );

            row.append(
                $('<td>').text(user.email)
            );

            const roleBadge = $('<span>')
                .addClass('badge')
                .addClass(getRoleClass(user.role))
                .text(capitalize(user.role));

            row.append(
                $('<td>').append(roleBadge)
            );

            const accountStatus = user.deleted_at
                ? 'deleted'
                : user.status;

            const statusBadge = $('<span>')
                .addClass('badge')
                .addClass(getStatusClass(accountStatus))
                .text(capitalize(accountStatus));

            row.append(
                $('<td>').append(statusBadge)
            );

            row.append(
                $('<td>').text(formatDate(user.created_at))
            );

            const actions = $('<td>');

            const viewButton = $('<a>')
                .addClass('btn btn-sm btn-outline-primary')
                .attr('href', config.usersUrl + '/' + user.id)
                .text('View');

            actions.append(viewButton);

            row.append(actions);

            tbody.append(row);

        });

    }

    function getRoleClass(role) {

        switch (role) {

            case 'admin':
                return 'text-bg-danger';

            case 'doctor':
                return 'text-bg-primary';

            case 'staff':
                return 'text-bg-info';

            case 'patient':
                return 'text-bg-secondary';

            default:
                return 'text-bg-light';

        }

    }

    function getStatusClass(status) {

        switch (status) {

            case 'active':
                return 'text-bg-success';

            case 'inactive':
                return 'text-bg-warning';

            case 'deleted':
                return 'text-bg-danger';

            default:
                return 'text-bg-secondary';

        }

    }

    function capitalize(value) {

        if (!value) {
            return '-';
        }

        return value.charAt(0).toUpperCase()
            + value.slice(1);

    }

    function formatDate(value) {

        if (!value) {
            return '-';
        }

        const parts = value.split(' ')[0].split('-');

        if (parts.length !== 3) {
            return value;
        }

        return parts[2] + '-' + parts[1] + '-' + parts[0];

    }

    function renderPagination(pagination) {

        const container = $('#pagination');

        container.empty();

        const total = pagination.total;

        const page = pagination.page;

        const perPage = pagination.per_page;

        const totalPages = pagination.total_pages;

        const start = total === 0
            ? 0
            : ((page - 1) * perPage) + 1;

        const end = Math.min(page * perPage, total);

        $('#totalUsers').text(total + ' users');

        $('#paginationInfo').text(
            'Showing ' + start +
            '–' + end +
            ' of ' + total + ' users'
        );

        if (totalPages <= 1) {
            return;
        }

        addPageButton(
            'Previous',
            page - 1,
            page === 1
        );

        const startPage = Math.max(1, page - 2);

        const endPage = Math.min(totalPages, page + 2);

        for (let i = startPage; i <= endPage; i++) {

            addPageButton(
                i,
                i,
                false,
                i === page
            );

        }

        addPageButton(
            'Next',
            page + 1,
            page === totalPages
        );

    }

    function addPageButton(
        label,
        page,
        disabled = false,
        active = false
    ) {

        const item = $('<li>')
            .addClass('page-item');

        const button = $('<button>')
            .attr('type', 'button')
            .addClass('page-link')
            .text(label);

        if (disabled) {

            item.addClass('disabled');

            button.prop('disabled', true);

        }

        if (active) {

            item.addClass('active');

            button.attr('aria-current', 'page');

        }

        button.on('click', function () {

            if (disabled || active) {
                return;
            }

            currentPage = page;

            loadUsers();

        });

        item.append(button);

        $('#pagination').append(item);

    }

    function updateSortIcons() {

        $('.sort-icon').text('↕');

        $('.sort-button').each(function () {

            const column = $(this).data('column');

            const header = $(this).closest('th');

            header.removeAttr('aria-sort');

            if (column === sortBy) {

                $(this)
                    .find('.sort-icon')
                    .text(sortOrder === 'asc' ? '↑' : '↓');

                header.attr(
                    'aria-sort',
                    sortOrder === 'asc'
                        ? 'ascending'
                        : 'descending'
                );

            }

        });

    }

    function showError(message) {

        $('#errorMessage')
            .text(message)
            .removeClass('d-none');

        $('#totalUsers').text('Unavailable');

    }

    // Search after the user stops typing.
    $('#search').on('input', function () {

        clearTimeout(searchTimer);
        if (currentRequest) {
            currentRequest.abort();
        }
        disableExports();

        searchTimer = setTimeout(function () {

            currentPage = 1;

            loadUsers();

        }, 400);

    });

    // Apply dropdown filters.
    $('#role, #status, #deleted, #perPage')
        .on('change', function () {

            currentPage = 1;

            loadUsers();

        });

    // Column sorting.
    $('.sort-button').on('click', function () {

        const column = $(this).data('column');

        if (sortBy === column) {

            sortOrder = sortOrder === 'asc'
                ? 'desc'
                : 'asc';

        } else {

            sortBy = column;

            sortOrder = 'asc';

        }

        currentPage = 1;

        loadUsers();

    });

    // Clear filters.
    $('#resetFilters').on('click', function () {

        clearTimeout(searchTimer);

        $('#search').val('');

        $('#role').val('');

        $('#status').val('');

        $('#deleted').val('0');

        $('#perPage').val('10');

        currentPage = 1;

        sortBy = 'id';

        sortOrder = 'desc';

        loadUsers();

    });

});
