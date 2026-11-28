document.addEventListener('DOMContentLoaded', function () {

    const targetType = document.getElementById('target_type');

    const productRow = document.getElementById('product_ids')?.closest('tr');

    const categoryRow = document.getElementById('category_ids')?.closest('tr');

    if (!targetType || !productRow || !categoryRow) {
        return;
    }

    function updateTargetFields() {

        const selectedTarget = targetType.value;

        productRow.style.display =
            selectedTarget === 'products' ? '' : 'none';

        categoryRow.style.display =
            selectedTarget === 'categories' ? '' : 'none';
    }

    targetType.addEventListener('change', updateTargetFields);

    updateTargetFields();

});
