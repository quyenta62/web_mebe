@csrf
<div>
    <label for="facebook_group_id" class="label">Facebook Group ID</label>
    @if ($group->exists)
        {{-- Posts and crawl history are tied to this ID, so it cannot be changed. --}}
        <input id="facebook_group_id" type="text" value="{{ $group->facebook_group_id }}" class="input" disabled>
        <p class="hint">Không sửa được Group ID. Nếu nhập sai, hãy xoá group và thêm lại.</p>
    @else
        <input id="facebook_group_id" name="facebook_group_id" type="text" inputmode="numeric" required
               value="{{ old('facebook_group_id') }}" placeholder="123456789" class="input @error('facebook_group_id') is-invalid @enderror">
        @error('facebook_group_id')<p class="error">{{ $message }}</p>@enderror
    @endif
</div>
<div>
    <label for="url" class="label">Group URL</label>
    <input id="url" name="url" type="url" required value="{{ old('url', $group->url) }}"
           placeholder="https://www.facebook.com/groups/123456789/" class="input @error('url') is-invalid @enderror">
    @error('url')<p class="error">{{ $message }}</p>@enderror
</div>
<div>
    <label for="name" class="label">Tên group</label>
    <input id="name" name="name" type="text" maxlength="255" value="{{ old('name', $group->name) }}" class="input @error('name') is-invalid @enderror">
    @error('name')<p class="error">{{ $message }}</p>@enderror
</div>
<div>
    <input type="hidden" name="is_active" value="0">
    <label class="check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $group->is_active))>Active (được crawl tự động)</label>
</div>
<div class="row">
    <button type="submit" class="btn btn-primary">Lưu</button>
    <a href="{{ route('groups.index') }}" class="btn">Huỷ</a>
</div>
