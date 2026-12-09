{{--
    Card number / expiry / name inputs. Never pre-filled with old() — card data is
    never put back into the session. $disabledExpr: optional Alpine expression that
    disables (and so doesn't submit) the fields.
--}}
@php $disabledExpr = $disabledExpr ?? 'false'; @endphp
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4" x-data="{
        num: '', exp: '',
        fmtNum(v) { const d = v.replace(/\D/g, '').slice(0, 19); return d.replace(/(.{4})/g, '$1 ').trim(); },
        fmtExp(v) { const d = v.replace(/\D/g, '').slice(0, 4); return d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d; },
     }">
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Card Number</label>
        <input type="text" name="card_number" x-model="num" @input="num = fmtNum($event.target.value)"
               :disabled="{{ $disabledExpr }}"
               inputmode="numeric" autocomplete="off" autocorrect="off" spellcheck="false" maxlength="23"
               placeholder="1234 5678 9012 3456"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 font-mono dark:bg-gray-700 dark:text-white dark:border-gray-600 @error('card_number') border-red-500 @enderror">
        @error('card_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Expiry</label>
        <input type="text" name="card_expiry" x-model="exp" @input="exp = fmtExp($event.target.value)"
               :disabled="{{ $disabledExpr }}"
               inputmode="numeric" autocomplete="off" maxlength="5" placeholder="MM/YY"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 font-mono dark:bg-gray-700 dark:text-white dark:border-gray-600 @error('card_expiry') border-red-500 @enderror">
        @error('card_expiry')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Name on Card</label>
        <input type="text" name="card_name"
               :disabled="{{ $disabledExpr }}"
               autocomplete="off" maxlength="100"
               class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:text-white dark:border-gray-600 @error('card_name') border-red-500 @enderror">
        @error('card_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
    </div>
</div>
