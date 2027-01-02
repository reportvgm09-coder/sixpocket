@include('livewire.counter.sheet-head', ['eyebrow' => 'Customers', 'heading' => 'Add customer'])

<form class="sheet-body" id="add-customer" wire:submit="addCustomer">
    <label class="field">
        <span>Name</span>
        <input class="inp" wire:model="newName" autocomplete="off" maxlength="40" placeholder="Their name" required x-init="$el.focus()">
    </label>
    <label class="field">
        <span>Mobile</span>
        <input class="inp" wire:model="newPhone" type="tel" inputmode="numeric" autocomplete="off" maxlength="16" placeholder="98765 43210" required>
    </label>
    <label class="check">
        <input type="checkbox" wire:model="newMember">
        <span>Make them a member</span>
    </label>
    <p class="muted-line">A member gets a login code, shown next, and can put bills on their account.</p>
</form>

<footer class="sheet-foot">
    <button type="submit" form="add-customer" class="btn btn-go btn-lg" wire:loading.attr="disabled">Add customer</button>
</footer>
