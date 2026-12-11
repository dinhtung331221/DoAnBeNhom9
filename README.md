# TableTap - QR Table Ordering System

Ứng dụng PHP thuần cho phép khách quét QR tại bàn, xem menu, gửi món và yêu cầu thanh toán; nhân viên quản lý menu, bàn, QR và xử lý món trên màn hình bếp.

## Yêu cầu môi trường

- PHP 8.2 trở lên với `pdo_mysql`, `fileinfo`, `mbstring`.
- MariaDB/MySQL (đã kiểm thử MariaDB 10.4.32).
- Apache bật `mod_rewrite` và `AllowOverride All` (XAMPP mặc định đáp ứng).

## Cài đặt trên XAMPP

1. Đặt dự án tại `D:\xampp\htdocs\DoAnBeNhom9\DoAnBeNhom9`.
2. Bật Apache và MySQL trong XAMPP.
3. Để thử với dữ liệu mẫu có sẵn, nhập `database/TableTap-v7-database-demo.sql` trong phpMyAdmin. File tạo cơ sở dữ liệu `tabletap_v7_demo`.
4. Sao chép `.env.example` thành `.env`, rồi đặt `DB_DATABASE=tabletap_v7_demo`. Điền thông tin MySQL nếu máy dùng tài khoản hoặc mật khẩu khác.
5. Mở `http://localhost/DoAnBeNhom9/DoAnBeNhom9/public/`.

Khi dùng bộ dữ liệu cài mới cơ bản, tạo cơ sở dữ liệu `qr_table_ordering_db` và nhập `database/qr_table_ordering_db.sql` vào đó. Bản cài mới và bản demo đều đã có các cập nhật SQL.


Khi không cấu hình `APP_URL`, ứng dụng tự nhận thư mục và địa chỉ IPv4 của Apache. Để tạo QR dùng được trên điện thoại, mở trang quản trị bằng IP Wi-Fi của máy chạy XAMPP rồi tạo QR cho bàn. Hai thiết bị cần dùng chung mạng. Bạn cũng có thể đặt `APP_URL` theo địa chỉ Wi-Fi để tạo QR cùng địa chỉ này khi mở quản trị qua `localhost`.

## Tài khoản demo

| Vai trò | Tên đăng nhập | Mật khẩu |
|---|---|---|
| Admin | `admin` | `Admin@123` |
| Manager | `manager` | `Manager@123` |
| Cashier | `cashier` | `Cashier@123` |
| Kitchen | `kitchen` | `Kitchen@123` |
| Waiter | `waiter` | `Waiter@123` |
Khách quét QR tại bàn để đặt món, dùng mã giảm giá công khai, xem hóa đơn và đánh giá trong cùng phiên trình duyệt. Nhân viên vào **Nhân viên** hoặc mở đường dẫn `/login`.

## Điểm vào ứng dụng

- Web front controller: `public/index.php`.
- API front controller: cũng qua `public/index.php`, prefix `/api/`.
- PHP development server: `D:\xampp\php\php.exe -S localhost:8080 -t public router.php`.
- Schema đầy đủ: `database/qr_table_ordering_db.sql`.

## Chức năng đã triển khai

- Đăng nhập, đăng xuất, hash mật khẩu và phân quyền backend cho Admin, Manager, Cashier, Kitchen và Waiter.
- Xác thực bàn bằng QR, lưu quyền xem hóa đơn của khách trong phiên trình duyệt và dùng CSRF cho thao tác thay đổi dữ liệu.
- CRUD/ẩn danh mục, sản phẩm, size/giá; upload ảnh có kiểm tra MIME và dung lượng.
- Quản lý bàn, khu vực, sức chứa, trạng thái và ngừng sử dụng.
- Tạo và xóa QR theo từng bàn. Khi tạo QR mới, mã cũ của bàn tự hết hiệu lực. Token dùng để xác thực lưu dưới dạng SHA-256 và có ngày hết hạn.
- Menu responsive, chọn size, ghi chú, giỏ hàng, gửi món và gọi nhân viên/thanh toán.
- Giá/tên món được lấy lại từ database và lưu snapshot trong transaction khi đặt món.
- Màn hình bếp với luồng `pending -> preparing -> ready -> served` và lịch sử trạng thái.
- Màn hình thu ngân riêng: hàng đợi bàn, chi tiết hóa đơn, áp mã khuyến mãi và thanh toán một phần hoặc toàn bộ.
- Schema sẵn cho phiên bàn, hóa đơn gộp/tách, nhiều lần thanh toán, khuyến mãi và thông báo.

## Kiểm thử nhanh

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { D:\xampp\php\php.exe -l $_.FullName }
```

Chi tiết thiết kế và tiêu chí nghiệm thu nằm trong `docs/requirements.md`, `docs/design.md` và `docs/test-cases.md`.


## Thanh toán từ giỏ hàng

- **Tiền mặt.** Khách chọn **Đặt món và trả tiền mặt**, hóa đơn chờ thu hiện ngay trên điện thoại và tại quầy. Trên **Tổng quan**, nhân viên phục vụ bấm **Đã thu** sau khi nhận đủ tiền hoặc chọn **Hủy đơn** nếu khách đổi ý trước khi trả. Khi đã thu, doanh thu và hóa đơn cập nhật, đồng thời đơn xuất hiện trên màn hình Bếp.
- **Chuyển khoản.** Khách mở VietQR từ giỏ. Admin hoặc quản lý bấm **Đã thu** trên **Tổng quan** khi nhận tiền. **Chưa thu** giữ hóa đơn ở trạng thái chờ.
- Khách thanh toán theo từng lượt và có thể gọi thêm bằng cùng QR. Khi muốn rời đi, khách bấm **Báo trả bàn** trên hóa đơn đã thanh toán. Nhân viên bấm **Trả bàn** ở **Tổng quan** sau khi khách rời đi và tất cả món đã phục vụ, thu đủ. Bàn về **Sẵn sàng** và tiếp tục dùng cùng QR. Khách và quầy có thể dùng **In / Lưu PDF** để lưu chứng từ nội bộ.

## Giá vốn và báo cáo

Admin mở **Sản phẩm** để nhập giá vốn cho từng size. Hệ thống lưu giá vốn tại lúc đặt món. Giá vốn mới áp dụng cho đơn đặt sau khi lưu.

Trong **Báo cáo**, chọn khoảng ngày thanh toán để xem doanh thu sau giảm giá, giá vốn, lãi/lỗ gộp và chi tiết món. Hóa đơn có món chưa ghi nhận giá vốn được đánh dấu để tránh tính thiếu chi phí.

Với cơ sở dữ liệu MariaDB đã cài, chạy `database/migrations/20261127_product_cost.sql` trên database TableTap đang dùng trước khi cập nhật mã nguồn. Bản SQL cài mới đã có hai cột này.

## Cập nhật lên v7

Với dữ liệu đang dùng, chạy các tệp migration có tiền tố ngày trong `database/migrations` theo thứ tự tên tệp. Bản cập nhật đặt món không cần tài khoản dùng `20261211_guest_reviews.sql` để cho phép đánh giá từ phiên khách. `database/migrations/qr_table_ordering_db.sql` là bản SQL đã lưu từ trước khi gộp mã. Các bản SQL cài mới đã có sẵn các bảng và cột cần thiết.

- **Chốt ca:** Mỗi quầy dùng một ca mở tại một thời điểm. Nhập tiền đầu ca, ghi nhận các khoản thu trong TableTap, rồi nhập tiền đếm thực tế để lưu chênh lệch. Khoản thu ngoài thời gian mở ca không thuộc ca nào. Mục chờ thu là số dư chưa thanh toán tại thời điểm chốt.
- **Báo cáo:** Admin chọn khoảng ngày và tải CSV tổng hợp theo ngày. Điểm sao trung bình nằm trên trang báo cáo.
- **Hóa đơn khách:** Khi khoản thu được ghi nhận, khách thấy **Thanh toán thành công** và có thể gửi một đánh giá từ 1 đến 5 sao kèm nhận xét tùy chọn (tối đa 500 ký tự).
- **Best seller:** Món có tổng điểm trên 50 sao được đưa lên đầu menu theo tổng điểm giảm dần. Mỗi đánh giá của hóa đơn thanh toán đủ được cộng một lần cho từng món còn hiệu lực trên hóa đơn. Với cơ sở dữ liệu v7 đang dùng, chạy thêm `database/migrations/20261204_review_comments.sql` để lưu nhận xét.

## Mã giảm giá

Trong tài khoản admin, mở **Mã giảm giá → Tạo mã giảm giá**. Chọn giảm theo phần trăm hoặc theo số tiền, ngày bắt đầu và ngày kết thúc. Có thể thêm khung giờ hằng ngày, đơn tối thiểu và số ly/món tối thiểu. Ví dụ mã `MUA2GIAM10` giảm 10% khi có ít nhất 2 ly/món. Giờ áp dụng theo `Asia/Ho_Chi_Minh` mặc định. Khung giờ qua nửa đêm thuộc ngày bắt đầu của khung giờ đó.

Trong giỏ hàng, khách mở **Ưu đãi và mã giảm giá** để chọn mã phù hợp hoặc nhập mã thủ công. Tất cả mã đều dùng được khi đặt món không cần tài khoản nếu giỏ hàng đáp ứng điều kiện và mã còn hiệu lực. Giỏ hàng và hộp chọn phương thức hiển thị tạm tính, số tiền giảm và số tiền còn phải trả. Mỗi hóa đơn dùng một mã. Lượt được giữ khi lập hóa đơn, được tính khi thanh toán và được trả lại khi hóa đơn chưa thu tiền bị hủy hoặc không còn đạt điều kiện.

Hóa đơn chuyển khoản tạo mã VietQR ngay trong TableTap từ số tiền cần thanh toán và mã hóa đơn. Nút mở ứng dụng ngân hàng vẫn dùng liên kết VietQR.

Nếu đang dùng bản v7, nhập `database/migrations/20261204_promotions.sql` vào cơ sở dữ liệu hiện tại trước khi dùng tính năng này.
