{* Back-office configuration template for kmdynamichtmltoken *}
<div class="panel">
  <h3><i class="icon icon-cogs"></i> KM Dynamic HTML Token</h3>

  <form method="post" action="">
    <div class="form-group">
      <div class="checkbox">
        <label>
          <input type="checkbox" name="kmdht_apply_all" value="1" {if $apply_all}checked="checked"{/if}>
          {l s='Podmieniaj tokeny na wszystkich stronach' mod='kmdynamichtmltoken'}
        </label>
      </div>
      <p class="help-block">
        {l s='Gdy odznaczone: działa tylko na stronie głównej i stronach CMS.' mod='kmdynamichtmltoken'}
      </p>
    </div>

    <div class="form-group">
      <div class="checkbox">
        <label>
          <input type="checkbox" name="kmdht_debug" value="1" {if $debug_on}checked="checked"{/if}>
          {l s='Tryb debug (owijanie cen w <span> + znaczniki w HTML i logi)' mod='kmdynamichtmltoken'}
        </label>
      </div>
      <p class="help-block">
        {l s='W DEV zobaczysz komentarze <!-- KMDHT DEBUG ... --> i obwódkę wokół podmienionych cen.' mod='kmdynamichtmltoken'}
      </p>
    </div>

    <fieldset class="well">
      <legend>{l s='Mapowanie tokenów na produkty' mod='kmdynamichtmltoken'}</legend>
      <p class="help-block">
        {l s='W treści HTML używaj tokenów w nawiasach kwadratowych, np.' mod='kmdynamichtmltoken'}
        <code>[[PRICE_EXPRESS]]</code>.
        {l s='Tutaj przypisz im produkt i (opcjonalnie) kombinację.' mod='kmdynamichtmltoken'}
      </p>

      <table class="table table-bordered" id="kmdht-table">
        <thead>
          <tr>
            <th style="width:40%">{l s='Token (np. [[PRICE_EXPRESS]])' mod='kmdynamichtmltoken'}</th>
            <th style="width:20%">{l s='ID produktu' mod='kmdynamichtmltoken'}</th>
            <th style="width:20%">{l s='ID kombinacji (opcjonalnie)' mod='kmdynamichtmltoken'}</th>
            <th style="width:10%"></th>
          </tr>
        </thead>
        <tbody>
          {if $rows|@count}
            {foreach from=$rows item=row}
              <tr>
                <td><input class="form-control" type="text" name="kmdht_token[]" value="{$row.token|escape:'html'}" placeholder="[[PRICE_X]]"></td>
                <td><input class="form-control" type="number" name="kmdht_id_product[]" value="{$row.id_product|intval}" min="1"></td>
                <td><input class="form-control" type="number" name="kmdht_id_product_attribute[]" value="{if $row.id_product_attribute}{$row.id_product_attribute|intval}{/if}" min="0" placeholder=""></td>
                <td class="text-center">
                  <button type="button" class="btn btn-default btn-sm kmdht-del-row" title="{l s='Usuń wiersz' mod='kmdynamichtmltoken'}">
                    <i class="icon-trash"></i>
                  </button>
                </td>
              </tr>
            {/foreach}
          {else}
            <tr>
              <td><input class="form-control" type="text" name="kmdht_token[]" value="[[PRICE_EXPRESS]]"></td>
              <td><input class="form-control" type="number" name="kmdht_id_product[]" value=""></td>
              <td><input class="form-control" type="number" name="kmdht_id_product_attribute[]" value=""></td>
              <td class="text-center">
                <button type="button" class="btn btn-default btn-sm kmdht-del-row" title="{l s='Usuń wiersz' mod='kmdynamichtmltoken'}">
                  <i class="icon-trash"></i>
                </button>
              </td>
            </tr>
          {/if}
        </tbody>
      </table>

      <button type="button" id="kmdht-add-row" class="btn btn-default">
        <i class="icon-plus"></i> {l s='Dodaj wiersz' mod='kmdynamichtmltoken'}
      </button>

      <div class="help-block" style="margin-top:15px;">
        <strong>{l s='Przykłady' mod='kmdynamichtmltoken'}:</strong>
        <ul style="margin-top:5px;">
          <li><code>[[PRICE_EXPRESS]]</code> → {l s='produkt' mod='kmdynamichtmltoken'} <em>24</em></li>
          <li><code>[[PRICE_STANDARD]]</code> → {l s='produkt' mod='kmdynamichtmltoken'} <em>25</em></li>
          <li><code>[[PRICE_PROF40]]</code> → {l s='produkt' mod='kmdynamichtmltoken'} <em>26</em>, {l s='kombinacja' mod='kmdynamichtmltoken'} <em>40</em></li>
          <li><code>[[PRICE_PROF41]]</code> → {l s='produkt' mod='kmdynamichtmltoken'} <em>26</em>, {l s='kombinacja' mod='kmdynamichtmltoken'} <em>41</em></li>
        </ul>

        {l s='Wstaw w treści (np. Page Configuration Text) tokeny zamiast „twardych” cen, np.' mod='kmdynamichtmltoken'}
        <code>&lt;strong&gt;[[PRICE_EXPRESS]]&lt;/strong&gt;</code>,
        <code>&lt;strong&gt;[[PRICE_STANDARD]]&lt;/strong&gt;</code>,
        <code>&lt;strong&gt;[[PRICE_PROF40]]&lt;/strong&gt;</code>.
      </div>
    </fieldset>

    <div class="panel-footer">
      <button type="submit" name="submitKMDynamicTokenSave" class="btn btn-primary">
        <i class="icon icon-save"></i> {l s='Zapisz' mod='kmdynamichtmltoken'}
      </button>
    </div>
  </form>
</div>

{assign var=del_label value={l s='Usuń wiersz' mod='kmdynamichtmltoken' js=1}}

<script>
(function() {
  var tbody = document.querySelector('#kmdht-table tbody');
  var addBtn = document.getElementById('kmdht-add-row');
  var DEL_LABEL = '{$del_label}';

  function rowTpl(token, product, combination) {
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><input type="text" name="kmdht_token[]" class="form-control" placeholder="[[PRICE_X]]" value="'+(token||'')+'"/></td>'+
      '<td><input type="number" name="kmdht_id_product[]" class="form-control" min="1" value="'+(product||'')+'"/></td>'+
      '<td><input type="number" name="kmdht_id_product_attribute[]" class="form-control" min="0" value="'+(combination||'')+'"/></td>'+
      '<td class="text-center"><button type="button" class="btn btn-default btn-sm kmdht-del-row" title="'+DEL_LABEL+'"><i class="icon-trash"></i></button></td>';
    return tr;
  }

  if (addBtn) {
    addBtn.addEventListener('click', function() {
      tbody.appendChild(rowTpl('', '', ''));
    });
  }

  if (tbody) {
    tbody.addEventListener('click', function(e) {
      var btn = e.target.closest('.kmdht-del-row');
      if (btn) {
        var tr = btn.closest('tr');
        if (tbody.children.length > 1) {
          tr.remove();
        } else {
          tr.querySelector('input[name="kmdht_token[]"]').value = '';
          tr.querySelector('input[name="kmdht_id_product[]"]').value = '';
          tr.querySelector('input[name="kmdht_id_product_attribute[]"]').value = '';
        }
      }
    });
  }
})();
</script>
