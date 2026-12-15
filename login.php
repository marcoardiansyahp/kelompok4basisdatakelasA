    <main>
        <div class="latar-gerak relative grid min-h-[75vh] place-items-center overflow-hidden px-4 py-12">
            <span class="gelembung left-10 top-10 h-48 w-48 bg-emas"></span>
            <span class="gelembung bottom-10 right-10 h-64 w-64 bg-emerald-400" style="animation-delay:-4s"></span>
            <form method="post" class="masuk relative w-full max-w-sm space-y-4 rounded-3xl bg-white/95 p-7 shadow-2xl dark:bg-slate-900/95">
                <div class="melayang text-center text-5xl" aria-hidden="true">🔐</div>
                <div class="text-center">
                    <h1 class="text-xl font-extrabold">Masuk Petugas</h1>
                    <p class="mt-1 text-xs text-slate-500">Gunakan akun verifikator Anda</p>
                </div>
                <?= csrf_field() ?>
                <label class="block text-sm font-medium">Username<input name="username" required autofocus autocomplete="username" class="mt-1 <?= $input ?>"></label>
                <label class="block text-sm font-medium">Password
                    <span class="mt-1 flex gap-2">
                        <input type="password" name="password" required autocomplete="current-password" class="<?= $input ?>">
                        <button type="button" class="rounded-xl border px-3 dark:border-slate-600" aria-label="Tampilkan password"
                                onclick="const i=this.previousElementSibling;i.type=i.type==='password'?'text':'password'">👁️</button>
                    </span>
                </label>
                <button name="aksi" value="login" class="w-full rounded-xl bg-gradient-to-r from-navy to-blue-600 py-3 font-bold text-white transition hover:scale-[1.02]">Masuk</button>
            </form>
        </div>
    </main>
