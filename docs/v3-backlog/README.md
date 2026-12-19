# V3 implementation backlog

Local review items derived from the approved 44-destination/180-decision inventory. This file adds no new product decision. Nothing here marks a feature implemented.

Each item references the V3 destination, relevant approvals, current source files and acceptance criteria in the adjacent CSVs. Phase 7 validates every destination; only the explicit 3D portion of destinations 15/38 is deferred to phase 8.

| Item | Destination | Implementation phases | Status | Acceptance |
|---|---|---|---|---|
| V3-01 | داشبورد المنصة | 6 | Pending implementation / verification | الأرقام والتنبيهات مرتبطة بمصادرها وبالصلاحيات |
| V3-02 | الشركات | 2 و6 | Pending implementation / verification | إنشاء شركتين مستقلتين والتحقق من فصل البيانات |
| V3-03 | الباقات والاشتراكات | 6 | Pending implementation / verification | استثناء شركة وتخفيض الباقة بلا حذف البيانات |
| V3-04 | تفعيل المزايا | 6 | Pending implementation / verification | التفعيل والمنع مطبقين فالخادم بلا حذف |
| V3-05 | الأدوار وإعدادات الواجهة العامة | 2 و6 | Pending implementation / verification | المستخدم ما يتجاوزش الوكالة أو الفعل المسموح |
| V3-06 | قوالب الوثائق | 4 و6 | Pending implementation / verification | معلومات الشركة الصحيحة ومقارنة PDF بمرجع الصور |
| V3-07 | التخزين والنسخ | 6 | Pending implementation / verification | بقاء الملفات بعد النشر واسترجاع DB والتصاور |
| V3-08 | الدعم والنشاط | 2 و6 | Pending implementation / verification | جلسة مشاهدة محدودة وسجل وإنهاء فعلي للوصول |
| V3-09 | داشبورد الشركة | 3 و5 | Pending implementation / verification | الخلاصة كتفتح نفس السجلات، بلا خلط الشركات |
| V3-10 | طلبات الحجز | 3 | Pending implementation / verification | تأكيد واحد بلا إلغاء تلقائي للطلبات المتنافسة |
| V3-11 | جميع الكراءات | 3 و4 | Pending implementation / verification | الحالة التشغيلية مستقلة على حالة الأداء |
| V3-12 | التسليم والرجوع | 4 | Pending implementation / verification | الحالة تتبدّل بالتأكيد الفعلي مع حفظ التصحيح |
| V3-13 | روزنامة الكراء | 3 | Pending implementation / verification | التداخل والساعات والفترة متطابقين مع الحجز |
| V3-14 | السيارات | 3 | Pending implementation / verification | البداية بلا فيلتر، ومتاحة غير فالمدة كاملة |
| V3-15 | الصيانة والأضرار | 4 | Pending implementation / verification | التنبيه ما يفرضش دين ولا توقيف تلقائي افتراضياً |
| V3-16 | الوثائق والصلاحية | 3 و4 | Pending implementation / verification | فحص الصلاحية على مدة الكراء حسب إعداد المنصة |
| V3-17 | روزنامة الصيانة | 3 و4 | Pending implementation / verification | الفرق واضح بين صيانة وتوقيف يدوي صريح |
| V3-18 | لائحة الزبناء | 3 | Pending implementation / verification | الأرشفة والمنع والتجاوز حسب الإعداد والصلاحية بلا ضياع التاريخ |
| V3-19 | الديون | 5 | Pending implementation / verification | الاستحقاق افتراضياً نهار الرجوع، وتأخير مستقل على الأداء الجزئي |
| V3-20 | النظرة المالية | 5 | Pending implementation / verification | التحويل ماشي دخل والضمان منفصل على الكراء |
| V3-21 | الدفعات والفواتير | 5 | Pending implementation / verification | دفعة واحدة بلا تكرار، والزيادة رصيد ماشي مدخول إضافي |
| V3-22 | الضمانات | 5 | Pending implementation / verification | مبالغ الرجوع والاقتطاع واضحة، وشيك الضمان ما يزيدش البنك حتى يتحصّل |
| V3-23 | المصاريف | 5 | Pending implementation / verification | المصروف والأداء مترابطين بلا تكرار نفس العملية |
| V3-24 | التمويل | 5 | Pending implementation / verification | تتبع مبسّط، حفظ القديم، وتسديد مسجّل بلا خلط المصاريف |
| V3-25 | الشراء والبيع | 3 و5 | Pending implementation / verification | البيع ما يمسحش القديم، والمباعة ما تقبلش كراء جديد |
| V3-26 | تقارير المالية | 5 | Pending implementation / verification | الأرقام قابلة للرجوع للمصادر وصيغة الربح معلنة |
| V3-27 | تقارير الأسطول | 5 | Pending implementation / verification | الاستعمال والتوقف محسوبين بنفس قواعد التشغيل |
| V3-28 | تقارير الزبناء | 5 | Pending implementation / verification | الزبون والديون مطابقين للسجلات الأصلية |
| V3-29 | مقارنة الوكالات | 5 و6 | Pending implementation / verification | المقارنة غير بين الوكالات المخوّلة |
| V3-30 | معلومات الشركة | 2 و4 | Pending implementation / verification | تعديل شركة ما يبدّلش شركة أخرى ولا وثيقة قديمة |
| V3-31 | الوكالات | 2 و3 | Pending implementation / verification | حدود الاشتراك والصلاحيات والموقع الحالي للسيارة |
| V3-32 | الفريق والصلاحيات | 2 | Pending implementation / verification | مدير فـA وموظف فـB يبقى داخل صلاحيات كل وكالة |
| V3-33 | قواعد الكراء | 3 و6 | Pending implementation / verification | فصل ساعات الحجز عن التأخير، وعدم أداء الوقت داخل مهلة السماح |
| V3-34 | التنبيهات والإيميلات | 3 و6 | Pending implementation / verification | تنبيه صحيح بلا تأكيد حجز أو اتصال تلقائي ضمني |
| V3-35 | ربط الموقع | 3 و6 | Pending implementation / verification | الطلب للشركة الصحيحة وبلا كشف المالية الداخلية |
| V3-36 | الفورمات والواجهة | 6 | Pending implementation / verification | الخانات المطلوبة مطبّقة فالخادم بلا HTML عشوائي |
| V3-37 | ملف الكراء | 3 و4 و5 | Pending implementation / verification | دورة كاملة من الطلب حتى الرجوع والدين بلا نسخ السجل |
| V3-38 | ملف السيارة | 3 و4 و5 | Pending implementation / verification | نفس البيانات فالقوائم العامة والملف |
| V3-39 | ملف الزبون | 3 و4 و5 | Pending implementation / verification | الهوية والوثائق محمية والديون بنفس المصدر |
| V3-40 | الدخول | 2 | Pending implementation / verification | المستخدم ما يدخلش لسياق شركة غير مخوّلة |
| V3-41 | استرجاع كلمة السر | 2 | Pending implementation / verification | انتهاء الرابط وعدم إعادة استعماله |
| V3-42 | التحقق بخطوتين | 2 | Pending implementation / verification | الدخول والاسترجاع حسب السياسة بلا تجاوز |
| V3-43 | تهيئة الشركة | 2 و6 | Pending implementation / verification | استكمال التهيئة بلا تكرار البيانات |
| V3-44 | هوية المنصة | 6 | Pending implementation / verification | التغيير مركزي بلا كود، وهوية الشركات مستقلة |

These are review-sized destination items, to split into code changes during their stage. Detailed V1 evidence, paths and change descriptions are in `destinations-44.csv`; all 180 decisions remain traceable through `decisions-180.csv`. The task master specification remains `/workspace/rental-platform-v3-specification.md`.
