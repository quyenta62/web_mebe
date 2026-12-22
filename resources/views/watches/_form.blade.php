@php use App\Support\PostAnalyzer; @endphp
<div class="fields">
    <div class="wide-half">
        <label for="name" class="label">Món cần săn</label>
        <input id="name" name="name" maxlength="100" required class="input" placeholder="Xe đẩy Combi" value="{{ old('name', $watch->name) }}">
    </div>
    <div class="wide-half">
        <label for="keywords" class="label">Từ khoá</label>
        <input id="keywords" name="keywords" maxlength="500" required class="input" placeholder="xe combi, xe aprica" aria-describedby="keywords-help" value="{{ old('keywords', $watch->keywords) }}">
        <p class="hint" id="keywords-help">Dấu phẩy = hoặc. "xe combi" khớp tin có đủ hai chữ, không cần liền nhau. Phải gõ đúng dấu.</p>
    </div>
    <div class="wide-half">
        <label for="exclude_keywords" class="label">Bỏ tin có chữ (không bắt buộc)</label>
        <input id="exclude_keywords" name="exclude_keywords" maxlength="500" class="input" placeholder="hỏng, phụ kiện" value="{{ old('exclude_keywords', $watch->exclude_keywords) }}">
    </div>
    <div class="quarter">
        <label for="price_max" class="label">Giá tối đa</label>
        <div class="unit">
            <input id="price_max" name="price_max" type="number" min="1" max="100000" inputmode="numeric" class="input" placeholder="1500"
                   value="{{ old('price_max', $watch->price_max ? intdiv($watch->price_max, 1000) : '') }}">
            <span>nghìn</span>
        </div>
    </div>
    <div class="quarter">
        <label for="area" class="label">Khu vực</label>
        <select id="area" name="area" class="input">
            <option value="">Mọi nơi</option>
            @foreach (PostAnalyzer::AREAS as $key => $label)<option value="{{ $key }}" @selected(old('area', $watch->area) === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="row" style="column-gap: 2rem">
        <label class="check"><input type="checkbox" name="hide_shops" value="1" @checked($errors->any() ? old('hide_shops') : $watch->hide_shops)>Bỏ tin có vẻ là shop</label>
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $watch->is_active)>Đang săn</label>
    </div>
    <p class="hint" style="margin: 0">Tin không ghi giá hoặc khu vực vẫn được báo, để bạn không lỡ món hời.</p>
</div>
