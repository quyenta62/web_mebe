@php use App\Support\PostAnalyzer; @endphp
<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Món cần săn</label>
        <input id="name" name="name" maxlength="100" required class="form-control" placeholder="Xe đẩy Combi" value="{{ old('name', $watch->name) }}">
    </div>
    <div class="col-md-6">
        <label for="keywords" class="form-label">Từ khoá</label>
        <input id="keywords" name="keywords" maxlength="500" required class="form-control" placeholder="xe combi, xe aprica" value="{{ old('keywords', $watch->keywords) }}">
        <div class="form-text">Dấu phẩy = hoặc. "xe combi" khớp tin có đủ hai chữ, không cần liền nhau. Phải gõ đúng dấu.</div>
    </div>
    <div class="col-md-6">
        <label for="exclude_keywords" class="form-label">Bỏ tin có chữ (không bắt buộc)</label>
        <input id="exclude_keywords" name="exclude_keywords" maxlength="500" class="form-control" placeholder="hỏng, phụ kiện" value="{{ old('exclude_keywords', $watch->exclude_keywords) }}">
    </div>
    <div class="col-6 col-md-3">
        <label for="price_max" class="form-label">Giá tối đa</label>
        <div class="input-group">
            <input id="price_max" name="price_max" type="number" min="1" max="100000" inputmode="numeric" class="form-control" placeholder="1500"
                   value="{{ old('price_max', $watch->price_max ? intdiv($watch->price_max, 1000) : '') }}">
            <span class="input-group-text">nghìn</span>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <label for="area" class="form-label">Khu vực</label>
        <select id="area" name="area" class="form-select">
            <option value="">Mọi nơi</option>
            @foreach (PostAnalyzer::AREAS as $key => $label)<option value="{{ $key }}" @selected(old('area', $watch->area) === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="col-12 d-flex flex-wrap gap-4">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="hide_shops" value="1" id="hide_shops" @checked($errors->any() ? old('hide_shops') : $watch->hide_shops)>
            <label class="form-check-label" for="hide_shops">Bỏ tin có vẻ là shop</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked($errors->any() ? old('is_active') : $watch->is_active)>
            <label class="form-check-label" for="is_active">Đang săn</label></div>
    </div>
    <div class="col-12 form-text mt-1">Tin không ghi giá hoặc khu vực vẫn được báo, để bạn không lỡ món hời.</div>
</div>
