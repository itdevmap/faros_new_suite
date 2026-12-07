// Isolated design interactions only. No network calls, storage, permissions or application writes.
document.querySelectorAll('[data-tabs]').forEach(group=>{
 group.querySelectorAll('[role=tab]').forEach(tab=>tab.addEventListener('click',()=>{
  group.querySelectorAll('[role=tab]').forEach(t=>t.setAttribute('aria-selected',String(t===tab)));
  const notice=document.querySelector('#design-notice');
  notice.textContent='Rancangan tab '+tab.textContent.trim()+'. Isi utama tetap contoh visual; fitur backend belum diimplementasikan.';
 }));
});
const states={ready:'Contoh preview ditampilkan. Angka dan identitas seluruhnya SIMULASI.',loading:'Contoh loading: Mengambil bukti laporan… Tombol proses dinonaktifkan selama permintaan berjalan. Progress hanya jika worker mengirim data.',empty:'Contoh kosong: Belum ada bukti pada filter ini. Pilih periode lain atau periksa sumber. Saldo belum tersedia.',error:'Contoh error: Laporan belum dapat dimuat. Tidak ada perubahan tersimpan. Tombol Coba Lagi tersedia setelah respons gagal.',success:'Contoh success: Snapshot tersimpan di FAROS setelah respons server terverifikasi. Bukan approval closing dan tidak menulis SAP.'};
document.querySelectorAll('[data-state]').forEach(button=>button.addEventListener('click',()=>{
 document.querySelectorAll('[data-state]').forEach(b=>b.classList.toggle('active',b===button));
 document.querySelector('#design-notice').textContent=states[button.dataset.state];
 document.querySelector('#design-notice').setAttribute('data-selected-state',button.dataset.state);
}));
