<template>
  <div class="my-listings-tab">
    <div class="sec-head">
      <h1>إعلاناتي وباقاتي</h1>
      <div class="head-actions">
        <button type="button" class="btn sm" @click="openForm('bike')">
          + إضافة موتوسيكل للبيع
        </button>
        <button type="button" class="btn o sm" @click="openForm('product')">
          + إضافة منتج / قطعة غيار
        </button>
      </div>
    </div>

    <div v-if="loading" class="box" style="text-align:center; color:var(--mu); padding:32px;">
      جاري تحميل إعلاناتك والباقات...
    </div>

    <template v-else>
      <!-- Quota Summary Card -->
      <div class="box quota-card">
        <div class="quota-main">
          <div>
            <h3>رصيد الإعلانات المتاح لك</h3>
            <p v-if="quota.isUnlimited">
              لديك اشتراك مفتوح (<b>إعلانات غير محدودة</b>)
              <span v-if="quota.activeSubscription?.endsAt">حتى {{ quota.activeSubscription.endsAt }}</span>.
            </p>
            <p v-else>
              استخدمت <b>{{ quota.usedCount }}</b> من أصل <b>{{ quota.totalLimit }}</b>
              ({{ quota.freeLimit }} إعلان مجاني<span v-if="quota.bonusLimit > 0"> + {{ quota.bonusLimit }} من باقتك</span>).
            </p>
          </div>
          <span class="quota-pill" :class="{ limit: !quota.canCreate }">
            <template v-if="quota.isUnlimited">غير محدود</template>
            <template v-else-if="quota.canCreate">متبقي {{ quota.remainingCount }} إعلان</template>
            <template v-else>وصلت للحد الأقصى</template>
          </span>
        </div>

        <div v-if="quota.pendingSubscription" class="pending-sub-note">
          لديك طلب اشتراك قيد المراجعة في باقة <b>{{ quota.pendingSubscription.packageName }}</b> — سيتم تفعيل رصيدك فور اعتماد الإيصال.
        </div>

        <div v-if="!quota.canCreate" class="upgrade-prompt">
          لقد استخدمت إعلانك المجاني الواحد. اختر إحدى الباقات بالأسفل لإضافة موتوسيكلات أو منتجات أكثر على الموقع.
        </div>
      </div>

      <!-- Add Bike Listing Form -->
      <div v-if="activeForm === 'bike'" class="box form-card">
        <div class="form-head">
          <h3>إضافة موتوسيكل للبيع على الموقع</h3>
          <button type="button" class="btn o sm" @click="activeForm = null">إغلاق</button>
        </div>
        <form @submit.prevent="submitBike" class="listing-form">
          <div class="form-grid">
            <div class="fld">
              <label>اسم وموديل الموتوسيكل *</label>
              <input v-model="bikeForm.model_name" type="text" required placeholder="مثال: Zontes ZT350-T أو Benelli VLM" />
            </div>
            <div class="fld">
              <label>سنة الصنع *</label>
              <input v-model.number="bikeForm.year" type="number" min="1995" max="2030" required />
            </div>
            <div class="fld">
              <label>عدد الكيلومترات *</label>
              <input v-model.number="bikeForm.km" type="number" min="0" required placeholder="مثال: 12000" />
            </div>
            <div class="fld">
              <label>السعر المطلوب (ج.م) *</label>
              <input v-model.number="bikeForm.price" type="number" min="1000" required placeholder="مثال: 145000" />
            </div>
            <div class="fld">
              <label>رخصة سارية حتى</label>
              <input v-model="bikeForm.license_until" type="text" placeholder="مثال: أكتوبر 2027" />
            </div>
            <div class="fld">
              <label>رقم الهاتف للتواصل</label>
              <input v-model="bikeForm.seller_phone" type="tel" placeholder="010XXXXXXXX" />
            </div>
            <div class="fld span-2">
              <label>صورة الموتوسيكل</label>
              <input type="file" accept="image/jpeg,image/png,image/webp" @change="bikeImage = $event.target.files?.[0] || null" />
            </div>
            <div class="fld span-2">
              <label>وصف وحالة الموتوسيكل</label>
              <textarea v-model="bikeForm.notes" rows="3" placeholder="اكتب حالة الموتور، الصيانات، أو أي تفاصيل تهم المشتري..."></textarea>
            </div>
          </div>
          <div v-if="formError" class="err-box">{{ formError }}</div>
          <button type="submit" class="btn" :disabled="submitting">
            {{ submitting ? 'جاري النشر...' : 'نشر إعلان الموتوسيكل' }}
          </button>
        </form>
      </div>

      <!-- Add Product Listing Form -->
      <div v-if="activeForm === 'product'" class="box form-card">
        <div class="form-head">
          <h3>إضافة منتج / قطعة غيار على الموقع</h3>
          <button type="button" class="btn o sm" @click="activeForm = null">إغلاق</button>
        </div>
        <form @submit.prevent="submitProduct" class="listing-form">
          <div class="form-grid">
            <div class="fld">
              <label>اسم المنتج *</label>
              <input v-model="prodForm.name" type="text" required placeholder="مثال: خوذة MT أصلية أو شكمان رياضي" />
            </div>
            <div class="fld">
              <label>الماركة *</label>
              <input v-model="prodForm.brand" type="text" required placeholder="مثال: Zontes / Motul / MT" />
            </div>
            <div class="fld">
              <label>القسم</label>
              <select v-model="prodForm.category_id">
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
            </div>
            <div class="fld">
              <label>السعر (ج.م) *</label>
              <input v-model.number="prodForm.price" type="number" min="1" required placeholder="مثال: 1500" />
            </div>
            <div class="fld">
              <label>الكمية المتاحة</label>
              <input v-model.number="prodForm.stock" type="number" min="1" />
            </div>
            <div class="fld">
              <label>رقم الهاتف للتواصل</label>
              <input v-model="prodForm.seller_phone" type="tel" placeholder="010XXXXXXXX" />
            </div>
            <div class="fld span-2">
              <label>صورة المنتج</label>
              <input type="file" accept="image/jpeg,image/png,image/webp" @change="prodImage = $event.target.files?.[0] || null" />
            </div>
            <div class="fld span-2">
              <label>وصف المنتج</label>
              <textarea v-model="prodForm.description" rows="3" placeholder="حالة المنتج والموديلات التي يركب عليها..."></textarea>
            </div>
          </div>
          <div v-if="formError" class="err-box">{{ formError }}</div>
          <button type="submit" class="btn" :disabled="submitting">
            {{ submitting ? 'جاري النشر...' : 'نشر المنتج على الموقع' }}
          </button>
        </form>
      </div>

      <!-- My Published Listings -->
      <div class="box">
        <h3 style="margin-top:0;">إعلاناتي المنشورة ({{ bikes.length + products.length }})</h3>
        <div v-if="bikes.length === 0 && products.length === 0" style="color:var(--mu); font-size:14px; padding:12px 0;">
          لم تقم بإضافة أي موتوسيكل أو منتج بعد. يمكنك إضافة إعلان واحد مجاناً الآن!
        </div>
        <div v-else class="listings-grid">
          <div v-for="b in bikes" :key="'b-' + b.id" class="listing-row">
            <div class="listing-info">
              <span class="type-tag">موتوسيكل</span>
              <RouterLink :to="`/bikes/${b.slug}`" class="listing-title">{{ b.modelName }} · {{ b.year }}</RouterLink>
              <small>{{ b.priceFormatted }} · {{ Number(b.km).toLocaleString('en') }} كم</small>
            </div>
            <button type="button" class="btn o sm danger-btn" @click="removeListing('bike', b.id)">حذف</button>
          </div>
          <div v-for="p in products" :key="'p-' + p.id" class="listing-row">
            <div class="listing-info">
              <span class="type-tag prod">منتج</span>
              <RouterLink :to="`/p/${p.slug}`" class="listing-title">{{ p.name }}</RouterLink>
              <small>{{ p.priceFormatted }} · {{ p.brand }}</small>
            </div>
            <button type="button" class="btn o sm danger-btn" @click="removeListing('product', p.id)">حذف</button>
          </div>
        </div>
      </div>

      <!-- Subscription Packages Section -->
      <div ref="packagesSectionRef" class="box">
        <h3 style="margin-top:0;">باقات الإعلانات (لإضافة أكثر من إعلان)</h3>
        <p style="font-size:13.5px; color:var(--mu); margin-top:-4px;">
          لكل مستخدم إعلان واحد مجاني. لإضافة موتوسيكلات أو منتجات أكثر، اختر الباقة المناسبة لك:
        </p>

        <div v-if="packages.length === 0" style="color:var(--mu); font-size:14px;">
          لا توجد باقات متاحة حالياً.
        </div>
        <div v-else class="pkg-grid">
          <div
            v-for="pkg in packages"
            :key="pkg.id"
            class="pkg-card"
            :class="{ on: selectedPackage?.id === pkg.id }"
          >
            <div class="pkg-head">
              <b>{{ pkg.name }}</b>
              <span class="pkg-price">{{ pkg.priceFormatted }}</span>
            </div>
            <div class="pkg-meta">{{ pkg.quotaLabel }} · لمدة {{ pkg.durationDays }} يوم</div>
            <p v-if="pkg.description" class="pkg-desc">{{ pkg.description }}</p>
            <button type="button" class="btn sm full" @click="selectedPackage = pkg; subError = ''">
              {{ selectedPackage?.id === pkg.id ? 'الباقة المختارة ✓' : 'اشترك في هذه الباقة' }}
            </button>
          </div>
        </div>

        <!-- Subscription Payment & Receipt Form -->
        <div v-if="selectedPackage" class="sub-pay-box">
          <h4>تأكيد الاشتراك في: {{ selectedPackage.name }} ({{ selectedPackage.priceFormatted }})</h4>
          <form @submit.prevent="submitSubscription" class="listing-form">
            <div class="form-grid">
              <div class="fld">
                <label>طريقة الدفع *</label>
                <select v-model="subMethod" required>
                  <option value="vodafone_cash">فودافون كاش ({{ transferInfo.vodafoneCash || 'تواصل مع الإدارة' }})</option>
                  <option value="instapay">إنستاباي ({{ transferInfo.instapay || transferInfo.vodafoneCash || 'تواصل مع الإدارة' }})</option>
                </select>
              </div>
              <div class="fld">
                <label>صورة إيصال التحويل *</label>
                <input type="file" accept="image/jpeg,image/png,image/webp" required @change="subReceipt = $event.target.files?.[0] || null" />
              </div>
            </div>
            <div v-if="subError" class="err-box">{{ subError }}</div>
            <div style="display:flex; gap:8px;">
              <button type="submit" class="btn sm" :disabled="submittingSub">
                {{ submittingSub ? 'جاري الإرسال...' : 'إرسال طلب الاشتراك' }}
              </button>
              <button type="button" class="btn o sm" @click="selectedPackage = null">إلغاء</button>
            </div>
          </form>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/index.js'
import { useToastStore } from '@/stores/toast.js'
import { useUserStore } from '@/stores/user.js'

const toastStore = useToastStore()
const userStore = useUserStore()

const loading = ref(true)
const quota = ref({ freeLimit: 1, bonusLimit: 0, totalLimit: 1, isUnlimited: false, usedCount: 0, remainingCount: 1, canCreate: true })
const products = ref([])
const bikes = ref([])
const packages = ref([])
const categories = ref([])
const transferInfo = ref({ vodafoneCash: '', instapay: '' })

const activeForm = ref(null)
const submitting = ref(false)
const formError = ref('')
const packagesSectionRef = ref(null)

const bikeForm = ref({
  model_name: '',
  year: new Date().getFullYear(),
  km: 0,
  price: '',
  license_until: '',
  seller_phone: '',
  notes: ''
})
const bikeImage = ref(null)

const prodForm = ref({
  name: '',
  brand: '',
  category_id: null,
  price: '',
  stock: 1,
  seller_phone: '',
  description: ''
})
const prodImage = ref(null)

const selectedPackage = ref(null)
const subMethod = ref('vodafone_cash')
const subReceipt = ref(null)
const submittingSub = ref(false)
const subError = ref('')

const loadData = async () => {
  loading.value = true
  try {
    const [myRes, pkgRes, catsRes] = await Promise.all([
      api.getMyListings(),
      api.getListingPackages(),
      api.getCategories()
    ])
    quota.value = myRes?.quota || quota.value
    products.value = myRes?.products || []
    bikes.value = myRes?.bikes || []
    packages.value = pkgRes?.data || []
    transferInfo.value = {
      vodafoneCash: pkgRes?.vodafoneCash || '',
      instapay: pkgRes?.instapay || ''
    }
    categories.value = Array.isArray(catsRes) ? catsRes : (catsRes?.data || [])
    if (categories.value.length > 0 && !prodForm.value.category_id) {
      prodForm.value.category_id = categories.value[0].id
    }
    const phone = userStore.user?.phone || ''
    if (phone) {
      if (!bikeForm.value.seller_phone) bikeForm.value.seller_phone = phone
      if (!prodForm.value.seller_phone) prodForm.value.seller_phone = phone
    }
  } catch (_) {
    toastStore.show('تعذر تحميل بيانات الإعلانات والباقات', 'error')
  } finally {
    loading.value = false
  }
}

const openForm = (type) => {
  formError.value = ''
  if (!quota.value.canCreate) {
    toastStore.show('لقد استخدمت إعلانك المجاني الواحد — اشترك في باقة لإضافة المزيد', 'warning')
    packagesSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    return
  }
  activeForm.value = type
}

const submitBike = async () => {
  submitting.value = true
  formError.value = ''
  try {
    const fd = new FormData()
    Object.entries(bikeForm.value).forEach(([k, v]) => {
      if (v !== null && v !== '') fd.append(k, String(v))
    })
    if (bikeImage.value) fd.append('image', bikeImage.value)
    await api.createUserBikeListing(fd)
    toastStore.show('تم نشر إعلان الموتوسيكل بنجاح!', 'success')
    activeForm.value = null
    bikeForm.value = { model_name: '', year: new Date().getFullYear(), km: 0, price: '', license_until: '', seller_phone: userStore.user?.phone || '', notes: '' }
    bikeImage.value = null
    await loadData()
  } catch (err) {
    formError.value = err?.message || 'تعذر نشر الإعلان'
  } finally {
    submitting.value = false
  }
}

const submitProduct = async () => {
  submitting.value = true
  formError.value = ''
  try {
    const fd = new FormData()
    Object.entries(prodForm.value).forEach(([k, v]) => {
      if (v !== null && v !== '') fd.append(k, String(v))
    })
    if (prodImage.value) fd.append('image', prodImage.value)
    await api.createUserProduct(fd)
    toastStore.show('تم نشر المنتج بنجاح!', 'success')
    activeForm.value = null
    prodForm.value = { name: '', brand: '', category_id: categories.value[0]?.id || null, price: '', stock: 1, seller_phone: userStore.user?.phone || '', description: '' }
    prodImage.value = null
    await loadData()
  } catch (err) {
    formError.value = err?.message || 'تعذر نشر المنتج'
  } finally {
    submitting.value = false
  }
}

const removeListing = async (type, id) => {
  if (!confirm('هل أنت متأكد من حذف هذا الإعلان؟')) return
  try {
    await api.deleteUserListing(type, id)
    toastStore.show('تم حذف الإعلان بنجاح', 'success')
    await loadData()
  } catch (err) {
    toastStore.show(err?.message || 'تعذر حذف الإعلان', 'error')
  }
}

const submitSubscription = async () => {
  if (!selectedPackage.value || !subReceipt.value) {
    subError.value = 'يرجى إرفاق صورة إيصال التحويل'
    return
  }
  submittingSub.value = true
  subError.value = ''
  try {
    const fd = new FormData()
    fd.append('listing_package_id', String(selectedPackage.value.id))
    fd.append('payment_method', subMethod.value)
    fd.append('payment_receipt', subReceipt.value)
    const res = await api.subscribeToPackage(fd)
    toastStore.show(res?.message || 'تم إرسال طلب الاشتراك بنجاح', 'success')
    selectedPackage.value = null
    subReceipt.value = null
    await loadData()
  } catch (err) {
    subError.value = err?.message || 'تعذر إرسال طلب الاشتراك'
  } finally {
    submittingSub.value = false
  }
}

onMounted(loadData)
</script>

<style scoped>
.head-actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.quota-main {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}

.quota-main h3 {
  margin: 0 0 4px;
  font-size: 16px;
}

.quota-main p {
  margin: 0;
  font-size: 14px;
  color: var(--mu);
}

.quota-pill {
  padding: 6px 14px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
  background: #dcfce7;
  color: #166534;
}

.quota-pill.limit {
  background: #fef3c7;
  color: #92400e;
}

.pending-sub-note {
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 13px;
}

.upgrade-prompt {
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #fffbeb;
  border: 1px solid #fde68a;
  color: #92400e;
  font-size: 13px;
}

.form-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}

.form-head h3 {
  margin: 0;
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-bottom: 14px;
}

.fld {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.fld.span-2 {
  grid-column: span 2;
}

.fld label {
  font-size: 13px;
  color: var(--mu);
}

.fld input,
.fld select,
.fld textarea {
  border: 1px solid var(--ln);
  border-radius: 10px;
  padding: 9px 12px;
  font-size: 14px;
  font-family: inherit;
  background: #ffffff;
}

.err-box {
  background: #fef2f2;
  color: #b91c1c;
  padding: 10px 12px;
  border-radius: 10px;
  font-size: 13px;
  margin-bottom: 12px;
}

.listings-grid {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.listing-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border: 1px solid var(--ln);
  border-radius: 12px;
}

.listing-info {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.type-tag {
  align-self: flex-start;
  font-size: 11px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--sf);
}

.type-tag.prod {
  background: #eff6ff;
  color: #1d4ed8;
}

.listing-title {
  font-weight: 700;
  color: var(--ink);
  text-decoration: none;
}

.listing-title:hover {
  text-decoration: underline;
}

.pkg-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 12px;
  margin-top: 12px;
}

.pkg-card {
  border: 1px solid var(--ln);
  border-radius: 14px;
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pkg-card.on {
  border: 2px solid var(--ink);
}

.pkg-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
}

.pkg-price {
  font-size: 16px;
  font-weight: 800;
}

.pkg-meta {
  font-size: 13px;
  color: var(--mu);
}

.pkg-desc {
  margin: 0;
  font-size: 13px;
  color: var(--mu);
  line-height: 1.5;
}

.sub-pay-box {
  margin-top: 16px;
  padding: 16px;
  border-radius: 12px;
  background: var(--sf);
  border: 1px solid var(--ln);
}

.sub-pay-box h4 {
  margin: 0 0 12px;
}

@media (max-width: 640px) {
  .form-grid {
    grid-template-columns: 1fr;
  }

  .fld.span-2 {
    grid-column: span 1;
  }
}
</style>
