{{--
    The question about the modules a page-builder (json) template lists: keep the existing ones and add the new, make them all again, or change nothing.

    Included by : admin/templates/form (after saving a template that pages use), admin/pages/form (the page gets another json template).
    Data: none.  Posts: module_mode = keep | rebuild | none.
--}}
<label class="adm-check"><input type="radio" name="module_mode" value="keep" checked> ماژول‌های موجود حفظ شوند و فقط ماژول‌های جدید اضافه شوند</label>
<label class="adm-check"><input type="radio" name="module_mode" value="rebuild"> ماژول‌های این بخش‌ها حذف و همه از نو ساخته شوند</label>
<label class="adm-check"><input type="radio" name="module_mode" value="none"> هیچ تغییری در ماژول‌ها ایجاد نشود (ماژول‌های فعلی بدون تغییر می‌مانند و چیزی اضافه نمی‌شود)</label>
