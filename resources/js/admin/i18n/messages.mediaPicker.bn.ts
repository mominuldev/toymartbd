// Bangla half of messages.mediaPicker.ts: its own module so the Bangla catalog loads only when a session
// uses Bangla (AUDIT F-3). The key types come from the English half, so a missing key is a
// compile error.
import type { mediaPickerEn } from './messages.mediaPicker';

export const mediaPickerBn: Record<keyof typeof mediaPickerEn, string> = {
    'picker.dialog': 'মিডিয়া বেছে নিন',
    'picker.close': 'বন্ধ করুন',
    'picker.tabs': 'মিডিয়ার উৎস',
    'picker.tab.library': 'লাইব্রেরি',
    'picker.tab.upload': 'আপলোড',

    'picker.product.title': 'পণ্যের ছবি বেছে নিন',
    'picker.product.replaceTitle': 'ছবি {n} বদলান',
    'picker.product.replaceVideo': 'ভিডিও বদলান',
    'picker.product.subtitle': '{product} · গ্যালারিতে {max}টির মধ্যে {count}টি ছবি আছে',
    'picker.product.hint': 'পণ্যের ছবি: বর্গাকার 1:1, অন্তত 1200 × 1200। JPG, PNG, WebP বা AVIF, সর্বোচ্চ 10 MB। পণ্য প্রকাশের আগে ইংরেজি ও বাংলা দুই alt text-ই লাগবে।',
    'picker.product.uploadHint': 'JPG, PNG, WebP বা AVIF · প্রতিটি সর্বোচ্চ 10 MB · বর্গাকার 1:1, ন্যূনতম 1200 × 1200 · ভিডিও: MP4 বা WebM, সর্বোচ্চ 50 MB · আপলোড যাবে {folder} ফোল্ডারে',
    'picker.product.open': 'লাইব্রেরি থেকে বেছে নিন',
    'picker.product.attachFailed': '{name} যোগ করা যায়নি: {reason}',
    'picker.product.attached': 'গ্যালারিতে {count}টি ছবি যোগ হয়েছে',

    'picker.folders': 'ফোল্ডার',
    'picker.search': 'মিডিয়া খুঁজুন',
    'picker.searchIn': '{folder}-এর {count}টি ফাইলে খুঁজুন',
    'picker.grid': 'লাইব্রেরির ফাইল',
    'picker.showing': '{total}টির মধ্যে {shown}টি দেখানো হচ্ছে',
    'picker.empty': 'এখানে এখনও কোনো ফাইল নেই। আপলোড ট্যাবে আপলোড করুন।',
    'picker.noResults': '“{search}”-এর সাথে কোনো ফাইল মেলেনি।',
    'picker.clearSearch': 'খোঁজা মুছুন',

    'picker.flag.crop': '1:1 নয় — ক্রপ হবে',
    'picker.flag.small': '{min} px-এর কম',
    'picker.flag.processing': 'এখনও প্রসেস হচ্ছে',
    'picker.pick': '{name}, {meta}',
    'picker.pickOrdered': '{name}, {meta}, বাছাই {n}',

    'picker.altWarningOne': 'বাছাই করা 1টি ছবির বাংলা alt text নেই। এখনই যোগ করতে পারেন, তবে alt text না দেওয়া পর্যন্ত পণ্যটি অপ্রকাশিত থাকবে।',
    'picker.altWarningMany': 'বাছাই করা {count}টি ছবির বাংলা alt text নেই। এখনই যোগ করতে পারেন, তবে alt text না দেওয়া পর্যন্ত পণ্যটি অপ্রকাশিত থাকবে।',
    'picker.uploadAltWarning': 'পণ্য প্রকাশের আগে নতুন {count}টি ছবিতে ইংরেজি ও বাংলা alt text লাগবে।',
    'picker.addAlt': 'Alt text যোগ করুন',

    'picker.footer.ordered': '{count}টি বাছাই · নম্বর গ্যালারির ক্রম ঠিক করে, 1 হলো প্রধান ছবি',
    'picker.footer.single': '{count}টি বাছাই',
    'picker.footer.full': '{count}টি বাছাই · গ্যালারিতে আর {max}টির জায়গা আছে',
    'picker.footer.upload': '{ready}টি যোগের জন্য প্রস্তুত · ব্যর্থ {failed}টি যোগ হবে না',
    'picker.footer.uploadNoFailed': '{ready}টি যোগের জন্য প্রস্তুত',
    'picker.maxReached': 'গ্যালারিতে আর {max}টির জায়গা আছে। অন্যটি বাছতে একটি ছবি বাদ দিন।',
    'picker.insert': 'যোগ করুন',
    'picker.insertOne': '1টি ছবি যোগ করুন',
    'picker.insertMany': '{count}টি ছবি যোগ করুন',
    'picker.inserting': 'যোগ হচ্ছে…',

    'picker.drop': 'এখানে ছবি ছাড়ুন বা ব্রাউজ করুন',
    'picker.dropActive': 'আপলোড করতে ছাড়ুন',
    'picker.browse': 'ফাইল ব্রাউজ করুন',
    'picker.uploadQueue': 'আপলোড',
};
