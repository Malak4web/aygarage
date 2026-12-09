<template>
  <div v-if="loading" class="order-success-page in">
    <div class="success-card">
      <p>جاري تحميل تفاصيل الطلب...</p>
    </div>
  </div>
  <div v-else-if="notFound || !order" class="order-not-found in">
    <EmptyState
      icon="box"
      title="الطلب ده مش موجود"
      description="اتأكد من رقم الطلب المكتوب في الرابط أو شوف طلباتك السابقة من صفحة الحساب."
      action-label="الذهاب لطلباتي"
      action-to="/account?tab=orders"
    />
  </div>
  <div v-else class="order-success-page in">
    <div class="success-card">
      <div class="icon-circle">
        <AppIcon name="check" :size="36" :stroke-width="2.5" />
      </div>

      <h1>تم استلام طلبك بنجاح!</h1>
      <p class="order-num">رقم الطلب: <b>#{{ order.id }}</b></p>
      <p class="order-msg">
        {{ order.deliveryMethod === 'pickup'
          ? 'شكراً لثقتك في جراج أبو يوسف. هنكلمك على رقمك أول ما الطلب يجهز للاستلام.'
          : 'شكراً لثقتك في جراج أبو يوسف. هنكلمك على رقمك نأكد الطلب وميعاد التوصيل.' }}
      </p>

      <!-- Order Details if loaded -->
      <div v-if="order" class="order-details-box">
        <h3>تفاصيل الطلب</h3>
        <div class="order-items-list">
          <div v-for="item in order.items" :key="item.lineId || item.productId || item.id" class="order-item-row">
            <div class="order-item-info">
              <b>{{ item.product?.name || item.name }}</b>
              <small>{{ item.qty }} × {{ (item.selectedOption?.price || item.product?.price || item.unitPrice || 0).toLocaleString('en') }} ج.م</small>
            </div>
            <span class="order-item-total">
              {{ (((item.selectedOption?.price || item.product?.price || item.unitPrice || 0) * item.qty)).toLocaleString('en') }} ج.م
            </span>
          </div>
        </div>

        <div class="order-summary-breakdown">
          <div class="row">
            <span>المنتجات</span>
            <b>{{ order.subtotalNum?.toLocaleString('en') || 0 }} ج.م</b>
          </div>
          <div v-if="order.discountNum" class="row">
            <span>الخصم</span>
            <b class="disc">− {{ order.discountNum.toLocaleString('en') }} ج.م</b>
          </div>
          <div class="row">
            <span>التوصيل</span>
            <b>{{ order.deliveryFeeNum === 0 ? 'مجاناً' : `${order.deliveryFeeNum} ج.م` }}</b>
          </div>
          <div class="row total-row">
            <span>الإجمالي</span>
            <b>{{ order.total }}</b>
          </div>
        </div>

        <div class="delivery-info">
          <div>طريقة الاستلام: <b>{{ order.deliveryMethod === 'pickup' ? 'استلام من الجراج' : 'توصيل للبيت' }}</b></div>
          <div>طريقة الدفع: <b>{{ paymentMethodLabel }}</b></div>
          <div v-if="transferAccount" class="transfer-box">
            <span>{{ order.paymentMethod === 'vodafone_cash' ? 'رقم فودافون كاش للتحويل:' : 'حساب إنستاباي للتحويل:' }}</span>
            <div class="transfer-box-row">
              <b dir="ltr">{{ transferAccount }}</b>
              <button type="button" class="btn-copy-sm" @click="copyAccount">
                {{ copied ? 'تم النسخ ✓' : 'نسخ' }}
              </button>
            </div>
          </div>
          <div v-if="order.deliveryMethod === 'pickup'">
            مقر الاستلام: <b>جراج أبو يوسف، فرع مصر القديمة</b>
          </div>
          <div v-else-if="order.customer?.address">
            العنوان: <b>{{ order.customer.address }}، {{ order.customer.area }}{{ order.customer.governorate ? `، ${order.customer.governorate}` : '' }}</b>
          </div>
          <div v-if="order.bosta?.trackingNumber" style="margin-top: 8px; padding-top: 8px; border-top: 1px dashed var(--ln);">
            رقم تتبع بوسطة: <b>{{ order.bosta.trackingNumber }}</b>
            <span style="margin-inline-start: 8px; font-size: 13px; color: var(--mu);">({{ order.bosta.stateLabel }})</span>
            <div style="margin-top: 6px;">
              <a :href="order.bosta.trackingUrl" target="_blank" rel="noopener" class="btn o sm">
                تتبع الشحنة على بوسطة
              </a>
            </div>
          </div>
        </div>
      </div>

      <div class="order-perks-box">
        <div class="perk-row">
          <AppIcon :name="order?.deliveryMethod === 'pickup' ? 'pin' : 'truck'" :size="20" />
          <span v-if="order?.deliveryMethod === 'pickup'">
            <b>جاهز للاستلام من الجراج</b>
          </span>
          <span v-else>
            التوصيل المتوقع: <b>{{ order?.deliveryDate || storeConfig.deliveryEstimate.replace(/^يوصلك\s*/, '') }}</b>
          </span>
        </div>
        <div class="perk-row">
          <AppIcon name="shield" :size="20" />
          <span>ضمان أصالة القطع واسترجاع {{ storeConfig.returnDays }} يوم</span>
        </div>
      </div>

      <div class="success-actions">
        <RouterLink to="/account?tab=orders" class="btn">
          تابع طلبك في حسابي
        </RouterLink>
        <RouterLink to="/" class="btn o">
          العودة للرئيسية
        </RouterLink>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { storeConfig } from '@/config/store.js'
import { api } from '@/api/index.js'
import EmptyState from '@/components/common/EmptyState.vue'
import AppIcon from '@/components/common/AppIcon.vue'

const route = useRoute()
const order = ref(null)
const loading = ref(true)
const notFound = ref(false)
const copied = ref(false)

const paymentMethodLabel = computed(() => {
  const pm = order.value?.paymentMethod
  if (pm === 'vodafone_cash') return 'فودافون كاش'
  if (pm === 'instapay') return 'إنستاباي (InstaPay)'
  if (pm === 'pickup') return 'الدفع عند الاستلام في الجراج'
  return 'كاش عند الاستلام'
})

const transferAccount = computed(() => {
  const pm = order.value?.paymentMethod
  if (pm === 'vodafone_cash') {
    return storeConfig.vodafoneCashNumber || storeConfig.bookingVodafoneCashNumber || storeConfig.phone || ''
  }
  if (pm === 'instapay') {
    return storeConfig.instapayAddress || storeConfig.bookingInstapayAddress || storeConfig.phone || ''
  }
  return ''
})

const copyAccount = async () => {
  if (!transferAccount.value) return
  try {
    await navigator.clipboard.writeText(transferAccount.value)
    copied.value = true
    setTimeout(() => { copied.value = false }, 2000)
  } catch (e) {}
}

onMounted(async () => {
  loading.value = true
  notFound.value = false
  try {
    order.value = await api.getOrder(route.params.id)
    if (!order.value) {
      notFound.value = true
    }
  } catch (e) {
    notFound.value = true
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.order-success-page {
  padding-top: 40px;
  padding-bottom: 60px;
  display: flex;
  justify-content: center;
}

.success-card {
  max-width: 580px;
  width: 100%;
  background: #ffffff;
  border: 1px solid var(--ln);
  border-radius: var(--radius-box);
  padding: 40px 32px;
  text-align: center;
  box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
}

.icon-circle {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: var(--oksoft);
  color: var(--ok);
  display: grid;
  place-items: center;
  margin: 0 auto 20px;
}

.success-card h1 {
  font-size: 26px;
  font-weight: 800;
  margin: 0 0 8px;
}

.order-num {
  font-size: 16px;
  color: var(--mu);
  margin: 0 0 12px;
}

.order-num b {
  color: var(--ink);
}

.order-msg {
  font-size: 14.5px;
  color: var(--mu);
  line-height: 1.7;
  margin: 0 0 24px;
}

.order-details-box {
  background: var(--sf);
  border: 1px solid var(--ln);
  border-radius: var(--radius-card);
  padding: 20px;
  margin-bottom: 24px;
  text-align: start;
}

.order-details-box h3 {
  margin: 0 0 14px;
  font-size: 16px;
  border-bottom: 1px solid var(--ln);
  padding-bottom: 8px;
}

.order-items-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-bottom: 14px;
}

.order-item-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 13.5px;
  padding-bottom: 8px;
  border-bottom: 1px dashed var(--ln);
}

.order-item-info b {
  display: block;
}

.order-item-info small {
  color: var(--mu);
}

.order-item-total {
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.order-summary-breakdown {
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 14px;
  border-bottom: 1px solid var(--ln);
  padding-bottom: 12px;
  margin-bottom: 12px;
}

.order-summary-breakdown .row {
  display: flex;
  justify-content: space-between;
}

.order-summary-breakdown .disc {
  color: var(--sale);
}

.total-row {
  font-size: 16px;
  font-weight: 800;
  margin-top: 4px;
  padding-top: 6px;
  border-top: 1px solid var(--ln);
}

.delivery-info {
  font-size: 13px;
  color: var(--mu);
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.delivery-info b {
  color: var(--ink);
}

.transfer-box {
  margin-top: 6px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #ffffff;
  border: 1px dashed var(--ink);
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.transfer-box-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.btn-copy-sm {
  background: var(--ink);
  color: #ffffff;
  border: none;
  border-radius: 6px;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}

.order-perks-box {
  background: var(--sf);
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 28px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  text-align: start;
}

.perk-row {
  display: flex;
  gap: 10px;
  align-items: center;
  font-size: 13.5px;
}

.success-actions {
  display: flex;
  gap: 12px;
  justify-content: center;
  flex-wrap: wrap;
}

.success-actions .btn {
  flex: 1;
  min-width: 180px;
}
</style>
